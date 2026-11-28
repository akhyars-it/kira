<?php

namespace Tests\Feature\Kira;

use App\Models\Account;
use App\Models\Category;
use App\Models\RecurringCommitment;
use App\Models\Transaction;
use App\Services\TransactionLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Shared setup. The Kira migrations seed three accounts and six categories.
 */
abstract class KiraTestCase extends TestCase
{
    use RefreshDatabase;

    protected function account(string $name): Account
    {
        return Account::where('name', $name)->sole();
    }

    protected function category(string $name = 'Food & Dining'): Category
    {
        return Category::where('name', $name)->sole();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function record(array $attributes = []): Transaction
    {
        return app(TransactionLedgerService::class)->record([
            'type' => 'expense',
            'account_id' => $this->account('Maybank MAE')->id,
            'category_id' => $this->category()->id,
            'amount_sen' => 1000,
            'merchant_or_note' => 'Nasi Lemak',
            'transacted_on' => now()->toDateString(),
            'source' => 'manual',
            ...$attributes,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function commitment(array $attributes = []): RecurringCommitment
    {
        return RecurringCommitment::create([
            'title' => 'TikTok PayLater',
            'kind' => 'bnpl_instalment',
            'amount_sen' => 4990,
            'due_day' => 15,
            'total_installments' => 3,
            'paid_installments' => 0,
            'status' => 'active',
            ...$attributes,
        ]);
    }
}
