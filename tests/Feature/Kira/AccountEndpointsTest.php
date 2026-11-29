<?php

namespace Tests\Feature\Kira;

use App\Models\Account;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\TestWith;

class AccountEndpointsTest extends KiraTestCase
{
    public function test_seeded_accounts_are_backfilled_with_an_institution(): void
    {
        $this->assertSame('mae', $this->account('Maybank MAE')->institution);
        $this->assertSame('tng', $this->account('TNG eWallet')->institution);
        $this->assertSame('spending', $this->account('TNG eWallet')->account_group);
    }

    public function test_dashboard_exposes_card_fields_month_stats_and_transfer_destination(): void
    {
        $maybank = $this->account('Maybank MAE');
        $this->record(['amount_sen' => 1500]);
        $this->record([
            'type' => 'transfer',
            'category_id' => null,
            'to_account_id' => $this->account('Cash')->id,
            'amount_sen' => 700,
        ]);
        $this->record(['amount_sen' => 9900, 'transacted_on' => now()->subMonthNoOverflow()->toDateString()]);

        $response = $this->get('/');

        $response->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Kira/Index')
            ->where('accounts.0.institution', 'mae')
            ->where('accounts.0.count_in_available_funds', true)
            ->has('accounts.0.color')
            ->has('accounts.0.credit_limit_sen')
            ->where("accountMonthStats.{$maybank->id}.expense_sen", 1500)
            ->where("accountMonthStats.{$maybank->id}.income_sen", 0)
            ->where('transactions.0.to_account.name', 'Cash'));
    }

    public function test_valid_payload_creates_an_account(): void
    {
        $response = $this->post('/accounts', [
            'name' => 'ASB',
            'type' => 'bank',
            'institution' => 'asb',
            'opening_balance_sen' => 1000000,
            'count_in_available_funds' => false,
        ]);

        $response->assertSessionHasNoErrors()->assertRedirect();
        $account = $this->account('ASB');
        $this->assertSame(1000000, $account->balance_sen);
        $this->assertFalse($account->count_in_available_funds);
    }

    public function test_rejects_an_unknown_institution(): void
    {
        $response = $this->post('/accounts', [
            'name' => 'Mystery',
            'type' => 'bank',
            'institution' => 'unknown',
            'opening_balance_sen' => 0,
        ]);

        $response->assertSessionHasErrors('institution');
        $this->assertDatabaseCount('accounts', 3);
    }

    public function test_update_does_not_change_the_balance(): void
    {
        $account = $this->account('Cash');

        $response = $this->patch("/accounts/{$account->id}", [
            'name' => 'Wallet',
            'type' => 'cash',
            'institution' => 'cash',
            'balance_sen' => 999999,
        ]);

        $response->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('Wallet', $account->refresh()->name);
        $this->assertSame(20000, $account->balance_sen);
    }

    public function test_adjusting_a_balance_records_the_difference_in_the_ledger(): void
    {
        $account = $this->account('Cash');

        $response = $this->post("/accounts/{$account->id}/adjust", ['balance_sen' => 15050]);

        $response->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(15050, $account->refresh()->balance_sen);
        $this->assertDatabaseHas('transactions', [
            'account_id' => $account->id,
            'type' => 'adjustment',
            'adjustment_flow' => 'out',
            'amount_sen' => 4950,
            'source' => 'manual',
        ]);
    }

    public function test_adjusting_to_the_current_balance_records_nothing(): void
    {
        $account = $this->account('Cash');

        $this->post("/accounts/{$account->id}/adjust", ['balance_sen' => 20000])->assertRedirect();

        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_deletes_an_account_without_history(): void
    {
        $account = $this->account('Cash');

        $this->delete("/accounts/{$account->id}")->assertSessionHasNoErrors();

        $this->assertModelMissing($account);
    }

    public function test_rejects_unconfirmed_deletion_of_an_account_that_received_a_transfer(): void
    {
        $cash = $this->account('Cash');
        $this->record(['type' => 'transfer', 'category_id' => null, 'to_account_id' => $cash->id]);

        $response = $this->delete("/accounts/{$cash->id}");

        $response->assertSessionHasErrors('account');
        $this->assertFalse($cash->refresh()->is_archived);
    }

    public function test_confirmed_deletion_archives_the_account_and_keeps_its_history(): void
    {
        $maybank = $this->account('Maybank MAE');
        $transaction = $this->record();
        $commitment = $this->commitment(['account_id' => $maybank->id]);

        $this->delete("/accounts/{$maybank->id}", ['confirm' => true])->assertSessionHasNoErrors();

        $this->assertTrue($maybank->refresh()->is_archived);
        $this->assertModelExists($transaction);
        $this->assertNull($commitment->refresh()->account_id);
    }

    public function test_rejects_a_new_transaction_on_an_archived_account(): void
    {
        Account::where('name', 'Cash')->update(['is_archived' => true]);

        $response = $this->post('/transactions', [
            'type' => 'expense',
            'account_id' => $this->account('Cash')->id,
            'category_id' => $this->category()->id,
            'amount_sen' => 100,
            'merchant_or_note' => 'Teh',
            'transacted_on' => now()->toDateString(),
        ]);

        $response->assertSessionHasErrors('account_id');
        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_splitting_from_another_account_moves_money_as_a_transfer(): void
    {
        $maybank = $this->account('Maybank MAE');

        $this->post('/accounts', [
            'name' => 'Rainy Day',
            'type' => 'bank',
            'card_theme' => 'glacier',
            'opening_balance_sen' => 50000,
            'funding_mode' => 'split_transfer',
            'source_account_id' => $maybank->id,
        ])->assertSessionHasNoErrors();

        $account = $this->account('Rainy Day');
        $this->assertSame(50000, $account->balance_sen);
        $this->assertSame(200000, $maybank->refresh()->balance_sen);
        $this->assertDatabaseHas('transactions', [
            'type' => 'transfer',
            'account_id' => $maybank->id,
            'to_account_id' => $account->id,
            'amount_sen' => 50000,
        ]);
    }

    public function test_splitting_without_a_source_account_creates_nothing(): void
    {
        $response = $this->post('/accounts', [
            'name' => 'Rainy Day',
            'type' => 'bank',
            'opening_balance_sen' => 50000,
            'funding_mode' => 'split_transfer',
        ]);

        $response->assertSessionHasErrors('source_account_id');
        $this->assertDatabaseCount('accounts', 3);
        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_reordering_changes_the_order_accounts_are_listed_in(): void
    {
        $ids = [
            $this->account('Cash')->id,
            $this->account('Maybank MAE')->id,
            $this->account('TNG eWallet')->id,
        ];

        $this->post('/accounts/reorder', ['ids' => $ids])->assertSessionHasNoErrors();

        $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('accounts.0.id', $ids[0])
            ->where('accounts.1.id', $ids[1])
            ->where('accounts.2.id', $ids[2]));
    }

    public function test_rejects_a_reorder_that_repeats_an_account(): void
    {
        $id = $this->account('Cash')->id;

        $this->post('/accounts/reorder', ['ids' => [$id, $id]])->assertSessionHasErrors('ids.0');
    }

    #[TestWith(['obsidian'])]
    #[TestWith(['midnight'])]
    #[TestWith(['crimson'])]
    #[TestWith(['emerald'])]
    #[TestWith(['rose_gold'])]
    #[TestWith(['glacier'])]
    #[TestWith(['amethyst'])]
    #[TestWith(['sunset_amber'])]
    #[TestWith(['titanium'])]
    #[TestWith(['forest'])]
    #[TestWith(['ocean'])]
    #[TestWith(['pure_carbon'])]
    public function test_saves_each_card_theme(string $theme): void
    {
        $account = $this->account('TNG eWallet');

        $this->patch("/accounts/{$account->id}", [
            'name' => $account->name, 'type' => 'ewallet', 'card_theme' => $theme,
        ])->assertSessionHasNoErrors();

        $this->assertSame($theme, $account->refresh()->card_theme);
    }

    public function test_rejects_an_unknown_card_theme(): void
    {
        $account = $this->account('TNG eWallet');

        $response = $this->patch("/accounts/{$account->id}", [
            'name' => $account->name, 'type' => 'ewallet', 'card_theme' => 'neon',
        ]);

        $response->assertSessionHasErrors('card_theme');
        $this->assertSame('midnight', $account->refresh()->card_theme);
    }
}
