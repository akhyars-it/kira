<?php

namespace Tests\Feature\Kira;

use App\Models\Iou;
use App\Models\SavingsGoal;
use App\Models\Transaction;
use App\Services\HealthScoreService;
use App\Services\TransactionLedgerService;
use Inertia\Testing\AssertableInertia;

class TransactionEditTest extends KiraTestCase
{
    public function test_editing_the_amount_and_account_moves_the_balances(): void
    {
        $transaction = $this->record(['amount_sen' => 1000]);
        $mae = $this->account('Maybank MAE')->balance_sen;
        $cash = $this->account('Cash')->balance_sen;

        $this->edit($transaction, [
            'account_id' => $this->account('Cash')->id,
            'amount_sen' => 2500,
            'category_id' => $this->category('Transport')->id,
            'merchant_or_note' => 'Grab',
            'transacted_on' => '2026-11-01',
            'payment_method' => 'cash',
        ])->assertSessionHasNoErrors();

        $this->assertSame($mae + 1000, $this->account('Maybank MAE')->balance_sen);
        $this->assertSame($cash - 2500, $this->account('Cash')->balance_sen);
        $transaction->refresh();
        $this->assertSame('Grab', $transaction->merchant_or_note);
        $this->assertSame('2026-11-01', $transaction->transacted_on->toDateString());
        $this->assertSame('cash', $transaction->payment_method);
    }

    public function test_editing_a_transfer_moves_all_three_balances(): void
    {
        $transfer = $this->record([
            'type' => 'transfer', 'category_id' => null, 'amount_sen' => 3000,
            'to_account_id' => $this->account('Cash')->id,
        ]);
        $before = fn (string $name) => $this->account($name)->balance_sen;
        [$mae, $cash, $tng] = [$before('Maybank MAE'), $before('Cash'), $before('TNG eWallet')];

        $this->edit($transfer, ['amount_sen' => 1000, 'to_account_id' => $this->account('TNG eWallet')->id])
            ->assertSessionHasNoErrors();

        $this->assertSame($mae + 2000, $before('Maybank MAE'));
        $this->assertSame($cash - 3000, $before('Cash'));
        $this->assertSame($tng + 1000, $before('TNG eWallet'));
    }

    public function test_a_category_of_the_other_kind_is_refused_and_nothing_moves(): void
    {
        $transaction = $this->record();
        $balance = $this->account('Maybank MAE')->balance_sen;

        $this->edit($transaction, ['amount_sen' => 9000, 'category_id' => $this->category('Salary')->id])
            ->assertSessionHasErrors('category_id');

        $this->assertSame($balance, $this->account('Maybank MAE')->balance_sen);
        $this->assertSame(1000, $transaction->refresh()->amount_sen);
    }

    public function test_editing_a_bill_payment_corrects_the_amount_still_owed(): void
    {
        $commitment = $this->commitment(['remaining_balance_sen' => 20000]);
        $payment = $this->record(['recurring_commitment_id' => $commitment->id, 'amount_sen' => 4990]);

        $this->edit($payment, ['amount_sen' => 5990])->assertSessionHasNoErrors();

        $this->assertSame(14010, $commitment->refresh()->remaining_balance_sen);
        $this->assertSame(1, $commitment->paid_installments);
    }

    public function test_editing_a_goal_transfer_corrects_the_saved_amount(): void
    {
        $goal = SavingsGoal::create(['title' => 'Trip', 'icon' => 'plane', 'target_sen' => 100000]);
        app(TransactionLedgerService::class)->contributeToGoal(
            $goal, 5000, $this->account('Maybank MAE')->id, $this->account('Cash')->id,
        );

        $this->edit(Transaction::sole(), ['amount_sen' => 2000])->assertSessionHasNoErrors();

        $this->assertSame(2000, $goal->refresh()->saved_sen);
    }

    public function test_an_iou_entry_keeps_its_amount(): void
    {
        $this->post('/ious', [
            'direction' => 'owed_to_me', 'person_name' => 'Ali', 'amount_sen' => 4000,
            'account_id' => $this->account('Cash')->id, 'occurred_on' => now()->toDateString(),
        ]);
        $entry = Iou::sole()->transactions()->sole();

        $this->edit($entry, ['amount_sen' => 1])->assertSessionHasErrors('amount_sen');
        $this->edit($entry, ['merchant_or_note' => 'Lunch money'])->assertSessionHasNoErrors();

        $this->assertSame(16000, $this->account('Cash')->balance_sen);
        $this->assertSame('Lunch money', $entry->refresh()->merchant_or_note);
    }

    public function test_adjustments_can_be_edited_and_deleted(): void
    {
        $cash = $this->account('Cash');
        $this->post("/accounts/{$cash->id}/adjust", ['balance_sen' => 25000]);
        $adjustment = Transaction::sole();

        $this->edit($adjustment, ['amount_sen' => 1000])->assertSessionHasNoErrors();
        $this->assertSame(21000, $cash->refresh()->balance_sen);

        $this->delete("/transactions/{$adjustment->id}");
        $this->assertSame(20000, $cash->refresh()->balance_sen);
    }

    public function test_adjustments_are_left_out_of_income_spending_and_cashflow(): void
    {
        $cash = $this->account('Cash');
        $this->post("/accounts/{$cash->id}/adjust", ['balance_sen' => 120000]);
        $this->post("/accounts/{$cash->id}/adjust", ['balance_sen' => 90000]);

        $this->assertSame(90000, $cash->refresh()->balance_sen);
        $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('monthSummary.income_sen', 0)
            ->where('monthSummary.expense_sen', 0)
            ->missing("accountMonthStats.{$cash->id}"));
        $health = app(HealthScoreService::class)->compute();
        $this->assertFalse($health['has_history']);
        $this->assertSame('none', collect($health['pillars'])->firstWhere('key', 'cashflow')['figures']['basis']);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function edit(Transaction $transaction, array $changes)
    {
        $transaction->refresh();

        return $this->patch("/transactions/{$transaction->id}", [
            ...$transaction->only(['account_id', 'to_account_id', 'category_id', 'amount_sen', 'merchant_or_note']),
            'transacted_on' => $transaction->transacted_on->toDateString(),
            ...$changes,
        ]);
    }
}
