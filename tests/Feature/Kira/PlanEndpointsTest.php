<?php

namespace Tests\Feature\Kira;

use App\Models\Budget;
use App\Models\RecurringCommitment;
use App\Models\SavingsGoal;
use App\Models\Transaction;

class PlanEndpointsTest extends KiraTestCase
{
    public function test_saving_the_overall_budget_twice_keeps_one_row(): void
    {
        $this->post('/budgets', ['category_id' => null, 'limit_sen' => 50000])->assertSessionHasNoErrors();

        $this->post('/budgets', ['category_id' => null, 'limit_sen' => 70000])->assertSessionHasNoErrors();

        $this->assertSame(70000, Budget::sole()->limit_sen);
        $this->assertNull(Budget::sole()->category_id);
    }

    public function test_rejects_a_budget_for_an_income_category(): void
    {
        $response = $this->post('/budgets', [
            'category_id' => $this->category('Salary')->id,
            'limit_sen' => 100,
        ]);

        $response->assertSessionHasErrors('category_id');
        $this->assertDatabaseCount('budgets', 0);
    }

    public function test_creating_a_loan_derives_the_remaining_balance(): void
    {
        $this->post('/commitments', [
            'title' => 'PTPTN',
            'kind' => 'loan_financing',
            'provider' => 'PTPTN',
            'amount_sen' => 10000,
            'due_day' => 5,
            'total_installments' => 12,
            'paid_installments' => 3,
            'principal_total_sen' => 120000,
        ])->assertSessionHasNoErrors();

        $commitment = RecurringCommitment::sole();
        $this->assertSame(90000, $commitment->remaining_balance_sen);
        $this->assertSame('active', $commitment->status);
    }

    public function test_rejects_more_paid_instalments_than_the_tenure(): void
    {
        $response = $this->post('/commitments', [
            'title' => 'Phone',
            'kind' => 'bnpl_instalment',
            'amount_sen' => 100,
            'due_day' => 1,
            'total_installments' => 3,
            'paid_installments' => 4,
        ]);

        $response->assertSessionHasErrors('paid_installments');
        $this->assertDatabaseCount('recurring_commitments', 0);
    }

    public function test_paying_records_the_first_payment_amount_and_reversal_restores_progress(): void
    {
        $commitment = $this->commitment([
            'account_id' => $this->account('TNG eWallet')->id,
            'first_payment_sen' => 6000,
            'remaining_balance_sen' => 15980,
        ]);

        $this->post("/commitments/{$commitment->id}/pay")->assertSessionHasNoErrors();

        $transaction = Transaction::sole();
        $this->assertSame(6000, $transaction->amount_sen);
        $this->assertSame('ewallet', $transaction->payment_method);
        $this->assertSame(9980, $commitment->refresh()->remaining_balance_sen);
        $this->assertSame(2500, $this->account('TNG eWallet')->balance_sen);

        $this->delete("/transactions/{$transaction->id}");

        $this->assertSame(15980, $commitment->refresh()->remaining_balance_sen);
        $this->assertSame(0, $commitment->paid_installments);
        $this->assertSame(8500, $this->account('TNG eWallet')->balance_sen);
    }

    public function test_paying_a_reminder_only_commitment_leaves_the_ledger_alone(): void
    {
        $commitment = $this->commitment(['auto_record' => false]);

        $this->post("/commitments/{$commitment->id}/pay")->assertSessionHasNoErrors();

        $this->assertSame(1, $commitment->refresh()->paid_installments);
        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_rejects_paying_a_paused_commitment(): void
    {
        $commitment = $this->commitment(['status' => 'paused']);

        $response = $this->post("/commitments/{$commitment->id}/pay");

        $response->assertSessionHasErrors('commitment');
        $this->assertSame(0, $commitment->refresh()->paid_installments);
    }

    public function test_contributing_with_accounts_transfers_money_and_deleting_it_reverses_the_goal(): void
    {
        $goal = SavingsGoal::factory()->create(['target_sen' => 5000]);

        $this->post("/goals/{$goal->id}/contribute", [
            'amount_sen' => 5000,
            'from_account_id' => $this->account('Maybank MAE')->id,
            'to_account_id' => $this->account('Cash')->id,
        ])->assertSessionHasNoErrors();

        $this->assertSame('completed', $goal->refresh()->status);
        $this->assertSame(25000, $this->account('Cash')->balance_sen);

        $this->delete('/transactions/'.Transaction::sole()->id);

        $this->assertSame(0, $goal->refresh()->saved_sen);
        $this->assertSame('active', $goal->status);
        $this->assertSame(250000, $this->account('Maybank MAE')->balance_sen);
    }

    public function test_contributing_without_accounts_only_raises_the_saved_amount(): void
    {
        $goal = SavingsGoal::factory()->create(['saved_sen' => 100]);

        $this->post("/goals/{$goal->id}/contribute", ['amount_sen' => 250])->assertSessionHasNoErrors();

        $this->assertSame(350, $goal->refresh()->saved_sen);
        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_rejects_a_contribution_with_a_source_but_no_destination(): void
    {
        $goal = SavingsGoal::factory()->create();

        $response = $this->post("/goals/{$goal->id}/contribute", [
            'amount_sen' => 100,
            'from_account_id' => $this->account('Cash')->id,
        ]);

        $response->assertSessionHasErrors('to_account_id');
        $this->assertSame(0, $goal->refresh()->saved_sen);
    }
}
