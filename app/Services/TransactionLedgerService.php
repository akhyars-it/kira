<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Iou;
use App\Models\NotificationLog;
use App\Models\RecurringCommitment;
use App\Models\SavingsGoal;
use App\Models\Transaction;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class TransactionLedgerService
{
    /** How long after a bank alert a hand-entered transfer still replaces it. */
    private const REPLACE_ALERT_MINUTES = 30;

    /**
     * A transfer with an "iou_id" and no destination moves money in or out of one account,
     * decided by "iou_direction" (the IOU's own direction when omitted): "i_owe" money
     * arrives and "owed_to_me" money leaves, and "iou_settlement" reverses that for the
     * repayment. Being a transfer, it never counts as income or spending.
     */
    public function record(array $data): Transaction
    {
        return DB::transaction(function () use ($data) {
            $replaced = [];

            if (($data['merge_alerts'] ?? true) && $this->isOwnTransfer($data)) {
                $replaced = $this->removeAlertsFor($data);
            }

            unset($data['merge_alerts']);
            $amountSen = (int) $data['amount_sen'];
            $account = Account::lockForUpdate()->findOrFail($data['account_id']);

            if ($data['type'] === 'transfer' && empty($data['to_account_id']) && ! empty($data['iou_id'])) {
                $iou = Iou::lockForUpdate()->findOrFail($data['iou_id']);
                $data['iou_flow'] = Iou::flowFor(
                    $data['iou_direction'] ?? $iou->direction,
                    ! empty($data['iou_settlement']),
                );
            } elseif ($data['type'] === 'transfer') {
                Account::lockForUpdate()->findOrFail($data['to_account_id']);
            }

            $this->moveBalances($account, $data, $amountSen);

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

            $transaction = Transaction::create($data);

            if ($replaced !== []) {
                NotificationLog::whereIn('transaction_id', $replaced)->update([
                    'status' => NotificationLog::PAIRED_TRANSFER,
                    'transaction_id' => $transaction->id,
                ]);
            }

            $transaction->replacedBankAlert = $replaced !== [];

            return $transaction;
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

            $this->moveBalances($account, $transaction->getAttributes(), -$amountSen);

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
     * Correct an entry in place: its old effect on balances, goals and instalments is
     * undone and the new one applied. Links stay as they were.
     *
     * @param  array<string, mixed>  $changes
     */
    public function update(Transaction $tx, array $changes): Transaction
    {
        return DB::transaction(function () use ($tx, $changes) {
            $transaction = Transaction::lockForUpdate()->findOrFail($tx->id);
            $oldAmountSen = $transaction->amount_sen;
            $oldDate = $transaction->transacted_on->toDateString();

            $this->moveBalances(
                Account::lockForUpdate()->findOrFail($transaction->account_id),
                $transaction->getAttributes(),
                -$oldAmountSen,
            );

            $oldType = $transaction->type;
            $oldAccountId = $transaction->account_id;

            $transaction->fill(Arr::except($changes, ['iou_id', 'iou_flow']));

            if ($transaction->type !== 'adjustment') {
                $transaction->adjustment_flow = null;
            }

            if ($transaction->type !== $oldType) {
                $this->carryAlertToNewType($transaction, $oldType, $oldAccountId);
            }

            $this->moveBalances(
                Account::lockForUpdate()->findOrFail($transaction->account_id),
                $transaction->getAttributes(),
                $transaction->amount_sen,
            );

            $transaction->save();

            $differenceSen = $transaction->amount_sen - $oldAmountSen;

            if ($transaction->savings_goal_id !== null && $differenceSen !== 0) {
                SavingsGoal::lockForUpdate()->find($transaction->savings_goal_id)?->applyContribution($differenceSen);
            }

            if ($transaction->recurring_commitment_id !== null) {
                $this->correctInstalment($transaction, $differenceSen, $oldDate);
            }

            return $transaction;
        });
    }

    /**
     * Bring an account to a target balance by recording the difference in the ledger as
     * an adjustment, which is neither income nor spending.
     */
    public function adjustBalance(Account $account, int $targetSen, ?string $note = null): ?Transaction
    {
        return DB::transaction(function () use ($account, $targetSen, $note) {
            $deltaSen = $targetSen - Account::lockForUpdate()->findOrFail($account->id)->balance_sen;

            if ($deltaSen === 0) {
                return null;
            }

            return $this->record([
                'type' => 'adjustment',
                'adjustment_flow' => $deltaSen > 0 ? Transaction::IOU_IN : Transaction::IOU_OUT,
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

    /**
     * A transfer between two of the owner's accounts, typed in by hand.
     *
     * @param  array<string, mixed>  $data
     */
    private function isOwnTransfer(array $data): bool
    {
        return $data['type'] === 'transfer'
            && ($data['source'] ?? 'manual') === 'manual'
            && ! empty($data['to_account_id'])
            && empty($data['iou_id']);
    }

    /**
     * A bank alert that arrived just before the transfer was entered recorded one side
     * of it as spending or income. That entry is reversed and removed.
     *
     * @param  array<string, mixed>  $data
     * @return list<int> Ids of the removed entries.
     */
    private function removeAlertsFor(array &$data): array
    {
        $removed = [];

        foreach (['from' => ['out', 'account_id'], 'to' => ['in', 'to_account_id']] as $end => [$side, $column]) {
            $alert = Transaction::query()
                ->unpairedAlert($side)
                ->where('account_id', $data[$column])
                ->where('amount_sen', (int) $data['amount_sen'])
                ->whereDate('transacted_on', $data['transacted_on'])
                ->where('created_at', '>=', now()->subMinutes(self::REPLACE_ALERT_MINUTES))
                ->latest('id')
                ->first();

            if ($alert !== null) {
                $data["{$end}_alerted_at"] = $alert->created_at;
                $removed[] = $alert->id;
                $this->reverseAndDelete($alert);
            }
        }

        return $removed;
    }

    /**
     * When a captured entry becomes a transfer, its alert accounts for the end it was
     * on. An entry that stops being a transfer accounts for neither.
     */
    private function carryAlertToNewType(Transaction $transaction, string $oldType, int $oldAccountId): void
    {
        $transaction->from_alerted_at = null;
        $transaction->to_alerted_at = null;

        if ($transaction->type !== 'transfer' || $transaction->source !== 'notification_parser') {
            return;
        }

        if ($oldType === 'expense' && $transaction->account_id === $oldAccountId) {
            $transaction->from_alerted_at = $transaction->created_at;
        } elseif ($oldType !== 'expense' && $transaction->to_account_id === $oldAccountId) {
            $transaction->to_alerted_at = $transaction->created_at;
        }
    }

    /**
     * Apply an entry to its account balances. A negative amount undoes it.
     *
     * @param  array<string, mixed>  $entry
     */
    private function moveBalances(Account $account, array $entry, int $amountSen): void
    {
        $flow = $entry['iou_flow'] ?? $entry['adjustment_flow'] ?? null;
        $arrives = $entry['type'] === 'income' || $flow === Transaction::IOU_IN;

        $arrives
            ? $account->increment('balance_sen', $amountSen)
            : $account->decrement('balance_sen', $amountSen);

        if ($entry['type'] === 'transfer' && $flow === null && ! empty($entry['to_account_id'])) {
            Account::lockForUpdate()->findOrFail($entry['to_account_id'])->increment('balance_sen', $amountSen);
        }
    }

    private function correctInstalment(Transaction $transaction, int $differenceSen, string $oldDate): void
    {
        $commitment = RecurringCommitment::lockForUpdate()->find($transaction->recurring_commitment_id);

        if ($commitment === null) {
            return;
        }

        if ($commitment->remaining_balance_sen !== null) {
            $commitment->remaining_balance_sen -= $differenceSen;
        }

        if ($commitment->last_paid_date?->toDateString() === $oldDate) {
            $commitment->last_paid_date = $commitment->transactions()->max('transacted_on');
        }

        $commitment->save();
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
