<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Iou;
use App\Models\RecurringCommitment;
use App\Models\SavingsGoal;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;

class TransactionLedgerService
{
    /**
     * A transfer with an "iou_id" and no destination moves money in or out of one account,
     * decided by "iou_direction" (the IOU's own direction when omitted): "i_owe" money
     * arrives and "owed_to_me" money leaves, and "iou_settlement" reverses that for the
     * repayment. Being a transfer, it never counts as income or spending.
     */
    public function record(array $data): Transaction
    {
        return DB::transaction(function () use ($data) {
            $amountSen = (int) $data['amount_sen'];
            $account = Account::lockForUpdate()->findOrFail($data['account_id']);

            if ($data['type'] === 'expense') {
                $account->decrement('balance_sen', $amountSen);
            } elseif ($data['type'] === 'income') {
                $account->increment('balance_sen', $amountSen);
            } elseif ($data['type'] === 'transfer' && empty($data['to_account_id']) && ! empty($data['iou_id'])) {
                $iou = Iou::lockForUpdate()->findOrFail($data['iou_id']);
                $data['iou_flow'] = Iou::flowFor(
                    $data['iou_direction'] ?? $iou->direction,
                    ! empty($data['iou_settlement']),
                );
                $this->moveForIou($account, $data['iou_flow'], $amountSen);
            } elseif ($data['type'] === 'transfer') {
                $toAccount = Account::lockForUpdate()->findOrFail($data['to_account_id']);
                $account->decrement('balance_sen', $amountSen);
                $toAccount->increment('balance_sen', $amountSen);
            }

            // These only steer the branch above; they are not columns.
            unset($data['iou_direction'], $data['iou_settlement']);

            if (! empty($data['recurring_commitment_id'])) {
                $commitment = RecurringCommitment::lockForUpdate()->find($data['recurring_commitment_id']);

                if ($commitment) {
                    $this->applyInstalment($commitment, $amountSen, $data['transacted_on']);
                }
            }

            if (! empty($data['savings_goal_id'])) {
                SavingsGoal::lockForUpdate()->find($data['savings_goal_id'])?->applyContribution($amountSen);
            }

            if ($data['type'] === 'transfer') {
                $data['payment_method'] ??= 'transfer';
            }

            return Transaction::create($data);
        });
    }

    /**
     * Tick off the next payment of a commitment. Reminder-only commitments advance
     * their progress without touching the ledger.
     */
    public function payCommitment(RecurringCommitment $commitment, ?Account $account, string $paidOn): ?Transaction
    {
        return DB::transaction(function () use ($commitment, $account, $paidOn) {
            $locked = RecurringCommitment::lockForUpdate()->findOrFail($commitment->id);
            $amountSen = $locked->nextPaymentSen();

            if (! $locked->auto_record || $account === null) {
                $this->applyInstalment($locked, $amountSen, $paidOn);

                return null;
            }

            return $this->record([
                'type' => 'expense',
                'account_id' => $account->id,
                'category_id' => $locked->category_id,
                'recurring_commitment_id' => $locked->id,
                'amount_sen' => $amountSen,
                'merchant_or_note' => $locked->title,
                'transacted_on' => $paidOn,
                'source' => 'manual',
                'payment_method' => ['cash' => 'cash', 'ewallet' => 'ewallet', 'credit' => 'card'][$account->type] ?? 'transfer',
            ]);
        });
    }

    /**
     * Add to a goal, optionally moving real money between two accounts.
     */
    public function contributeToGoal(
        SavingsGoal $goal,
        int $amountSen,
        ?int $fromAccountId = null,
        ?int $toAccountId = null,
    ): void {
        DB::transaction(function () use ($goal, $amountSen, $fromAccountId, $toAccountId) {
            if ($fromAccountId === null) {
                SavingsGoal::lockForUpdate()->findOrFail($goal->id)->applyContribution($amountSen);

                return;
            }

            $this->record([
                'type' => 'transfer',
                'account_id' => $fromAccountId,
                'to_account_id' => $toAccountId,
                'category_id' => null,
                'savings_goal_id' => $goal->id,
                'amount_sen' => $amountSen,
                'merchant_or_note' => 'Savings: '.$goal->title,
                'transacted_on' => now()->toDateString(),
                'source' => 'manual',
            ]);
        });
    }

    /**
     * Delete a transaction and undo its effect on balances and installment progress.
     */
    public function reverseAndDelete(Transaction $tx): void
    {
        DB::transaction(function () use ($tx) {
            // Re-read under lock so a repeated request cannot reverse the same row twice.
            $transaction = Transaction::lockForUpdate()->findOrFail($tx->id);
            $amountSen = $transaction->amount_sen;
            $account = Account::lockForUpdate()->findOrFail($transaction->account_id);

            if ($transaction->type === 'expense') {
                $account->increment('balance_sen', $amountSen);
            } elseif ($transaction->type === 'income') {
                $account->decrement('balance_sen', $amountSen);
            } elseif ($transaction->iou_flow !== null) {
                $opposite = $transaction->iou_flow === Transaction::IOU_IN ? Transaction::IOU_OUT : Transaction::IOU_IN;
                $this->moveForIou($account, $opposite, $amountSen);
            } elseif ($transaction->type === 'transfer') {
                $account->increment('balance_sen', $amountSen);

                if ($transaction->to_account_id !== null) {
                    Account::lockForUpdate()
                        ->findOrFail($transaction->to_account_id)
                        ->decrement('balance_sen', $amountSen);
                }
            }

            $commitmentId = $transaction->recurring_commitment_id;
            $goalId = $transaction->savings_goal_id;
            $iouId = $transaction->iou_id;
            $transaction->delete();

            if ($iouId !== null) {
                $this->detachFromIou($iouId, $transaction->iou_flow);
            }

            if ($commitmentId !== null) {
                $this->reverseInstalment($commitmentId, $amountSen);
            }

            if ($goalId !== null) {
                SavingsGoal::lockForUpdate()->find($goalId)?->applyContribution(-$amountSen);
            }
        });
    }

    /**
     * Bring an account to a target balance by recording the difference in the ledger.
     */
    public function adjustBalance(Account $account, int $targetSen, ?string $note = null): ?Transaction
    {
        return DB::transaction(function () use ($account, $targetSen, $note) {
            $deltaSen = $targetSen - Account::lockForUpdate()->findOrFail($account->id)->balance_sen;

            if ($deltaSen === 0) {
                return null;
            }

            return $this->record([
                'type' => $deltaSen > 0 ? 'income' : 'expense',
                'account_id' => $account->id,
                'category_id' => null,
                'amount_sen' => abs($deltaSen),
                'merchant_or_note' => $note ?: 'Balance adjustment',
                'transacted_on' => now()->toDateString(),
                'source' => 'manual',
                'payment_method' => 'transfer',
            ]);
        });
    }

    private function moveForIou(Account $account, string $flow, int $amountSen): void
    {
        $flow === Transaction::IOU_IN
            ? $account->increment('balance_sen', $amountSen)
            : $account->decrement('balance_sen', $amountSen);
    }

    /**
     * Keep an IOU truthful after one of its ledger entries is removed.
     */
    private function detachFromIou(int $iouId, ?string $flow): void
    {
        $iou = Iou::lockForUpdate()->find($iouId);

        if ($iou === null) {
            return;
        }

        if ($flow === $iou->flow(isSettlement: true)) {
            // Without its repayment the IOU is open again.
            $iou->update(['is_settled' => false, 'settled_on' => null, 'settlement_account_id' => null]);
        } else {
            // The money never left or arrived, so settling must not move it back.
            $iou->update(['account_id' => null]);
        }
    }

    private function applyInstalment(RecurringCommitment $commitment, int $amountSen, string $paidOn): void
    {
        $commitment->paid_installments += 1;
        $commitment->last_paid_date = $paidOn;

        // Left unclamped so that reversing an overpayment restores the exact figure.
        if ($commitment->remaining_balance_sen !== null) {
            $commitment->remaining_balance_sen -= $amountSen;
        }

        if ($commitment->total_installments !== null
            && $commitment->paid_installments >= $commitment->total_installments) {
            $commitment->status = 'completed';
        }

        $commitment->save();
    }

    private function reverseInstalment(int $commitmentId, int $amountSen): void
    {
        $commitment = RecurringCommitment::lockForUpdate()->find($commitmentId);

        if ($commitment === null) {
            return;
        }

        $commitment->paid_installments = max(0, $commitment->paid_installments - 1);
        $commitment->last_paid_date = $commitment->transactions()->max('transacted_on');

        if ($commitment->remaining_balance_sen !== null) {
            $commitment->remaining_balance_sen += $amountSen;
        }

        if ($commitment->status === 'completed'
            && $commitment->total_installments !== null
            && $commitment->paid_installments < $commitment->total_installments) {
            $commitment->status = 'active';
        }

        $commitment->save();
    }
}
