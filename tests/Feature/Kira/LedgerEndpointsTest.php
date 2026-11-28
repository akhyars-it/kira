<?php

namespace Tests\Feature\Kira;

use App\Models\Budget;
use App\Models\Category;
use App\Models\Transaction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia;

class LedgerEndpointsTest extends KiraTestCase
{
    public function test_manual_entry_without_a_commitment_is_recorded(): void
    {
        $response = $this->post('/transactions', [
            'type' => 'expense',
            'account_id' => $this->account('Cash')->id,
            'category_id' => $this->category()->id,
            'amount_sen' => 250,
            'merchant_or_note' => 'Teh',
            'transacted_on' => now()->toDateString(),
        ]);

        $response->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(19750, $this->account('Cash')->balance_sen);
    }

    public function test_deleting_an_expense_restores_the_balance(): void
    {
        $transaction = $this->record(['amount_sen' => 1234]);

        $this->delete("/transactions/{$transaction->id}")->assertRedirect();

        $this->assertModelMissing($transaction);
        $this->assertSame(250000, $this->account('Maybank MAE')->balance_sen);
    }

    public function test_deleting_income_removes_it_from_the_balance(): void
    {
        $transaction = $this->record([
            'type' => 'income',
            'category_id' => $this->category('Salary')->id,
            'amount_sen' => 5000,
        ]);

        $this->delete("/transactions/{$transaction->id}")->assertRedirect();

        $this->assertSame(250000, $this->account('Maybank MAE')->balance_sen);
    }

    public function test_deleting_a_transfer_reverses_both_accounts(): void
    {
        $transaction = $this->record([
            'type' => 'transfer',
            'category_id' => null,
            'to_account_id' => $this->account('Cash')->id,
            'amount_sen' => 3000,
        ]);

        $this->delete("/transactions/{$transaction->id}")->assertRedirect();

        $this->assertSame(250000, $this->account('Maybank MAE')->balance_sen);
        $this->assertSame(20000, $this->account('Cash')->balance_sen);
    }

    public function test_deleting_the_final_payment_reopens_the_commitment(): void
    {
        $commitment = $this->commitment(['paid_installments' => 2]);
        $transaction = $this->record(['recurring_commitment_id' => $commitment->id]);
        $this->assertSame('completed', $commitment->refresh()->status);

        $this->delete("/transactions/{$transaction->id}")->assertRedirect();

        $commitment->refresh();
        $this->assertSame(2, $commitment->paid_installments);
        $this->assertSame('active', $commitment->status);
        $this->assertNull($commitment->last_paid_date);
    }

    public function test_repeating_a_deletion_returns_404_and_reverses_only_once(): void
    {
        $transaction = $this->record(['amount_sen' => 1000]);
        $this->delete("/transactions/{$transaction->id}")->assertRedirect();

        $this->delete("/transactions/{$transaction->id}")->assertNotFound();

        $this->assertSame(250000, $this->account('Maybank MAE')->balance_sen);
    }

    public function test_updating_installments_down_to_the_paid_count_completes_the_commitment(): void
    {
        $commitment = $this->commitment(['paid_installments' => 2]);

        $response = $this->patch("/commitments/{$commitment->id}", [
            'title' => 'PayLater',
            'kind' => 'bnpl_instalment',
            'amount_sen' => 5000,
            'due_day' => 10,
            'total_installments' => 2,
        ]);

        $response->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('completed', $commitment->refresh()->status);
        $this->assertSame(5000, $commitment->amount_sen);
    }

    public function test_deleting_a_commitment_keeps_its_payments(): void
    {
        $commitment = $this->commitment();
        $transaction = $this->record(['recurring_commitment_id' => $commitment->id]);

        $this->delete("/commitments/{$commitment->id}")->assertRedirect();

        $this->assertModelMissing($commitment);
        $this->assertNull($transaction->refresh()->recurring_commitment_id);
    }

    public function test_clearing_a_budget_deletes_it(): void
    {
        $budget = Budget::create([
            'category_id' => $this->category()->id,
            'month' => now()->format('Y-m'),
            'limit_sen' => 10000,
        ]);

        $this->delete("/budgets/{$budget->id}")->assertRedirect();

        $this->assertModelMissing($budget);
    }

    public function test_pasted_csv_text_is_imported(): void
    {
        $response = $this->post('/import-csv', [
            'csv_text' => "date,description,debit,credit\n2026-11-01,Grab,12.50,\n",
            'account_id' => $this->account('Cash')->id,
            'category_id' => $this->category()->id,
        ]);

        $response->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(18750, $this->account('Cash')->balance_sen);
    }

    public function test_an_unreadable_csv_date_imports_nothing(): void
    {
        $file = UploadedFile::fake()->createWithContent(
            'statement.csv',
            "date,description,debit,credit\n2026-11-01,Grab,12.50,\nnot-a-date,Shop,1.00,\n",
        );

        $response = $this->post('/import-csv', [
            'file' => $file,
            'account_id' => $this->account('Cash')->id,
            'category_id' => $this->category()->id,
        ]);

        $response->assertSessionHasErrors('file');
        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseCount('import_batches', 0);
        $this->assertSame(20000, $this->account('Cash')->balance_sen);
    }

    public function test_captured_notification_is_dated_by_the_malaysian_calendar(): void
    {
        // 7am on 1 December in Kuala Lumpur is still 30 November in UTC.
        $this->travelTo(Carbon::parse('2026-11-30 23:00:00', 'UTC'));

        $this->postJson('/native/notification-capture', [
            'raw_text' => 'Payment of RM12.50 to ZUS COFFEE was successful',
        ])->assertCreated();

        $this->assertSame('2026-12-01', Transaction::sole()->transacted_on->format('Y-m-d'));
        $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('currentMonth', '2026-12')
            ->where('monthSummary.expense_sen', 1250));
    }

    public function test_captured_notification_goes_to_a_renamed_account_with_the_same_institution(): void
    {
        $tng = $this->account('TNG eWallet');
        $tng->update(['name' => 'My TnG']);

        $this->postJson('/native/notification-capture', [
            'raw_text' => 'Payment of RM12.50 to ZUS COFFEE was successful',
            'package' => 'my.com.tngdigital.ewallet',
        ])->assertCreated();

        $this->assertSame(7250, $tng->refresh()->balance_sen);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function transfer(array $extra = []): array
    {
        return [
            'type' => 'transfer',
            'account_id' => $this->account('Maybank MAE')->id,
            'to_account_id' => $this->account('Cash')->id,
            'amount_sen' => 10000,
            'merchant_or_note' => 'Move',
            'transacted_on' => '2026-11-20',
            ...$extra,
        ];
    }

    public function test_transfer_charges_become_a_separate_expense_on_the_source_account(): void
    {
        $this->post('/transactions', $this->transfer(['fee_sen' => 150]))->assertSessionHasNoErrors();

        $this->assertSame(239850, $this->account('Maybank MAE')->balance_sen);
        $this->assertSame(30000, $this->account('Cash')->balance_sen);
        $this->assertDatabaseHas('transactions', [
            'type' => 'expense',
            'account_id' => $this->account('Maybank MAE')->id,
            'category_id' => $this->category('Bills & Utilities')->id,
            'amount_sen' => 150,
            'merchant_or_note' => 'Charges: Move',
        ]);
    }

    public function test_transfer_charges_can_be_filed_under_other(): void
    {
        $other = Category::where('name', 'Other')->where('kind', 'expense')->sole();

        $this->post('/transactions', $this->transfer(['fee_sen' => 150, 'fee_category_id' => $other->id]));

        $this->assertDatabaseHas('transactions', ['category_id' => $other->id, 'amount_sen' => 150]);
    }

    public function test_zero_charges_record_only_the_transfer(): void
    {
        $this->post('/transactions', $this->transfer(['fee_sen' => 0]))->assertSessionHasNoErrors();

        $this->assertDatabaseCount('transactions', 1);
    }

    public function test_negative_charges_reject_the_whole_transfer(): void
    {
        $response = $this->post('/transactions', $this->transfer(['fee_sen' => -1]));

        $response->assertSessionHasErrors('fee_sen');
        $this->assertDatabaseCount('transactions', 0);
        $this->assertSame(250000, $this->account('Maybank MAE')->balance_sen);
    }

    public function test_unreadable_charges_explain_the_expected_format(): void
    {
        $response = $this->post('/transactions', $this->transfer(['fee_sen' => 'abc']));

        $response->assertSessionHasErrors(['fee_sen' => 'Enter the charges as an amount such as 1.50.']);
        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_charges_are_ignored_on_an_expense(): void
    {
        $this->post('/transactions', [
            ...$this->transfer(['fee_sen' => 500]),
            'type' => 'expense',
            'category_id' => $this->category()->id,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseCount('transactions', 1);
        $this->assertSame(240000, $this->account('Maybank MAE')->balance_sen);
    }
}
