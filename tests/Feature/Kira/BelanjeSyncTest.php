<?php

namespace Tests\Feature\Kira;

use App\Models\Account;
use App\Models\Budget;
use App\Models\Category;
use App\Services\CategoryCatalogService;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\TestWith;

class BelanjeSyncTest extends KiraTestCase
{
    public function test_fresh_install_lists_exactly_the_categories_in_order(): void
    {
        $names = fn (string $kind) => Category::where('kind', $kind)->orderBy('sort_order')->pluck('name')->all();

        $this->assertSame([
            'Food & Dining', 'Transport', 'Shopping', 'Bills & Utilities', 'Health', 'Entertainment',
            'Education', 'Gift', 'Groceries', 'Rent', 'Subscription', 'Travel', 'Loans & BNPL', 'Other',
            'Uncategorised',
        ], $names('expense'));
        $this->assertSame(['Salary', 'Freelance', 'Investment', 'Other', 'Uncategorised'], $names('income'));
        $this->assertSame('heart-pulse', $this->category('Health')->icon);
    }

    public function test_syncing_moves_a_replaced_categorys_records_and_merges_its_budget(): void
    {
        $legacy = Category::create(['name' => 'Personal Care', 'kind' => 'expense', 'bucket' => 'wants', 'icon' => 'heart']);
        $health = $this->category('Health');
        $transaction = $this->record(['category_id' => $legacy->id]);
        $commitment = $this->commitment(['category_id' => $legacy->id]);
        Budget::create(['category_id' => $legacy->id, 'month' => '2026-11', 'limit_sen' => 3000]);
        Budget::create(['category_id' => $health->id, 'month' => '2026-11', 'limit_sen' => 2000]);

        app(CategoryCatalogService::class)->sync();

        $this->assertModelMissing($legacy);
        $this->assertSame($health->id, $transaction->refresh()->category_id);
        $this->assertSame($health->id, $commitment->refresh()->category_id);
        $this->assertSame(5000, Budget::sole()->limit_sen);
    }

    public function test_syncing_removes_only_unused_extra_categories_and_can_run_again(): void
    {
        $unused = Category::create(['name' => 'Unused', 'kind' => 'expense']);
        $used = Category::create(['name' => 'Pets', 'kind' => 'expense']);
        $this->record(['category_id' => $used->id]);

        app(CategoryCatalogService::class)->sync();
        app(CategoryCatalogService::class)->sync();

        $this->assertModelMissing($unused);
        $this->assertModelExists($used);
        $this->assertDatabaseCount('categories', 21);
    }

    #[TestWith(['versa'])]
    #[TestWith(['asb'])]
    #[TestWith(['kwsp'])]
    public function test_a_savings_account_is_left_out_of_available_funds(string $institution): void
    {
        $this->post('/accounts', [
            'name' => 'Nest Egg',
            'type' => 'bank',
            'institution' => $institution,
            'account_group' => 'savings',
            'count_in_available_funds' => true,
            'opening_balance_sen' => 900000,
        ])->assertSessionHasNoErrors();

        $this->assertFalse($this->account('Nest Egg')->count_in_available_funds);
        $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('availableFundsSen', 278500)
            ->where('savingsTotalSen', 900000));
    }

    public function test_moving_a_savings_account_into_spending_counts_it_again(): void
    {
        $account = Account::create([
            'name' => 'Versa', 'type' => 'bank', 'institution' => 'versa',
            'account_group' => 'savings', 'count_in_available_funds' => false, 'balance_sen' => 100,
        ]);

        $this->patch("/accounts/{$account->id}", [
            'name' => 'Versa', 'type' => 'bank', 'institution' => 'other', 'account_group' => 'spending',
        ])->assertSessionHasNoErrors();

        $this->assertTrue($account->refresh()->count_in_available_funds);
    }
}
