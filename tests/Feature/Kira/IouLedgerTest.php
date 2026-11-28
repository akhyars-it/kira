<?php

namespace Tests\Feature\Kira;

use App\Models\Iou;
use App\Models\Transaction;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\TestWith;

class IouLedgerTest extends KiraTestCase
{
    private function createIou(string $direction, ?string $account = 'Cash', int $amountSen = 5000): Iou
    {
        $this->post('/ious', [
            'direction' => $direction,
            'person_name' => 'Ali',
            'amount_sen' => $amountSen,
            'account_id' => $account ? $this->account($account)->id : null,
            'occurred_on' => now()->toDateString(),
        ])->assertSessionHasNoErrors();

        return Iou::latest('id')->firstOrFail();
    }

    private function balance(string $account = 'Cash'): int
    {
        return $this->account($account)->balance_sen;
    }

    #[TestWith(['owed_to_me', 15000, 'out', 'Lent to Ali'])]
    #[TestWith(['i_owe', 25000, 'in', 'Borrowed from Ali'])]
    public function test_creating_a_linked_iou_moves_the_balance_through_one_transfer(
        string $direction,
        int $expectedSen,
        string $flow,
        string $label,
    ): void {
        $iou = $this->createIou($direction);

        $this->assertSame($expectedSen, $this->balance());
        $this->assertDatabaseHas('transactions', [
            'iou_id' => $iou->id,
            'type' => 'transfer',
            'to_account_id' => null,
            'iou_flow' => $flow,
            'merchant_or_note' => $label,
        ]);
    }

    public function test_iou_entries_are_listed_but_excluded_from_income_and_expense(): void
    {
        $this->createIou('owed_to_me');
        $this->createIou('i_owe');

        $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('transactions', 2)
            ->where('monthSummary.income_sen', 0)
            ->where('monthSummary.expense_sen', 0)
            ->where('accountMonthStats', [])
            ->where('categorySpendSen', []));
    }

    public function test_an_iou_without_an_account_leaves_the_ledger_alone(): void
    {
        $this->createIou('owed_to_me', account: null);

        $this->assertDatabaseCount('transactions', 0);
        $this->assertSame(20000, $this->balance());
    }

    #[TestWith(['owed_to_me', 'Repaid by Ali'])]
    #[TestWith(['i_owe', 'Repaid to Ali'])]
    public function test_settling_restores_the_original_balance(string $direction, string $label): void
    {
        $iou = $this->createIou($direction);

        $this->patch("/ious/{$iou->id}/settle")->assertSessionHasNoErrors();

        $this->assertSame(20000, $this->balance());
        $this->assertTrue($iou->refresh()->is_settled);
        $this->assertSame($this->account('Cash')->id, $iou->settlement_account_id);
        $this->assertDatabaseHas('transactions', ['iou_id' => $iou->id, 'merchant_or_note' => $label]);
    }

    public function test_settling_into_another_account_moves_only_that_account(): void
    {
        $iou = $this->createIou('owed_to_me');

        $this->patch("/ious/{$iou->id}/settle", ['account_id' => $this->account('TNG eWallet')->id]);

        $this->assertSame(15000, $this->balance());
        $this->assertSame(13500, $this->balance('TNG eWallet'));
    }

    public function test_settling_with_no_account_records_nothing_further(): void
    {
        $iou = $this->createIou('owed_to_me');

        $this->patch("/ious/{$iou->id}/settle", ['account_id' => null])->assertSessionHasNoErrors();

        $this->assertTrue($iou->refresh()->is_settled);
        $this->assertNull($iou->settlement_account_id);
        $this->assertSame(15000, $this->balance());
        $this->assertDatabaseCount('transactions', 1);
    }

    public function test_rejects_settling_twice(): void
    {
        $iou = $this->createIou('owed_to_me');
        $this->patch("/ious/{$iou->id}/settle");

        $response = $this->patch("/ious/{$iou->id}/settle");

        $response->assertSessionHasErrors(['iou' => 'This IOU is already settled.']);
        $this->assertSame(20000, $this->balance());
        $this->assertDatabaseCount('transactions', 2);
    }

    public function test_an_account_noted_before_balances_were_linked_is_not_moved_by_default(): void
    {
        $iou = Iou::factory()->create([
            'direction' => 'owed_to_me',
            'account_id' => $this->account('Cash')->id,
        ]);

        $this->patch("/ious/{$iou->id}/settle")->assertSessionHasNoErrors();

        $this->assertSame(20000, $this->balance());
        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_rejects_settling_into_the_original_account_once_it_is_archived(): void
    {
        $iou = $this->createIou('owed_to_me');
        $this->account('Cash')->update(['is_archived' => true]);

        $response = $this->patch("/ious/{$iou->id}/settle");

        $response->assertSessionHasErrors('account_id');
        $this->assertFalse($iou->refresh()->is_settled);
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_deleting_an_iou_rolls_back_every_balance_change(bool $settleFirst): void
    {
        $iou = $this->createIou('i_owe');

        if ($settleFirst) {
            $this->patch("/ious/{$iou->id}/settle", ['account_id' => $this->account('TNG eWallet')->id]);
        }

        $this->delete("/ious/{$iou->id}")->assertSessionHasNoErrors();

        $this->assertModelMissing($iou);
        $this->assertDatabaseCount('transactions', 0);
        $this->assertSame(20000, $this->balance());
        $this->assertSame(8500, $this->balance('TNG eWallet'));
    }

    public function test_deleting_the_repayment_entry_reopens_the_iou(): void
    {
        $iou = $this->createIou('owed_to_me');
        $this->patch("/ious/{$iou->id}/settle");

        $this->delete('/transactions/'.Transaction::latest('id')->value('id'));

        $this->assertFalse($iou->refresh()->is_settled);
        $this->assertNull($iou->settlement_account_id);
        $this->assertSame(15000, $this->balance());
    }

    public function test_deleting_the_original_entry_means_settling_moves_no_money(): void
    {
        $iou = $this->createIou('owed_to_me');
        $this->delete('/transactions/'.Transaction::sole()->id);

        $this->patch("/ious/{$iou->id}/settle")->assertSessionHasNoErrors();

        $this->assertNull($iou->refresh()->account_id);
        $this->assertSame(20000, $this->balance());
    }
}
