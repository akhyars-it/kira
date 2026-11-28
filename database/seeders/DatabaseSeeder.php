<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\Category;
use App\Models\RecurringCommitment;
use App\Models\User;
use App\Services\CategoryCatalogService;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        User::factory()->create([
            'name' => 'Akhyar',
            'email' => 'akira@kira.local',
        ]);

        // The migrations already seed these on a fresh database.
        $maybank = Account::firstOrCreate(['name' => 'Maybank MAE'], [
            'type' => 'bank',
            'balance_sen' => 250000, // RM 2,500.00
            'color' => '#FFC107',
            'institution' => 'mae',
            'card_theme' => 'obsidian',
        ]);

        $tng = Account::firstOrCreate(['name' => 'TNG eWallet'], [
            'type' => 'ewallet',
            'balance_sen' => 8500, // RM 85.00
            'color' => '#0066B3',
            'institution' => 'tng',
            'card_theme' => 'midnight',
        ]);

        app(CategoryCatalogService::class)->sync();

        $category = fn (string $name) => Category::where('name', $name)->where('kind', 'expense')->sole();
        $bills = $category('Bills & Utilities');
        $subscriptions = $category('Subscription');
        $health = $category('Health');
        $shopping = $category('Shopping');

        RecurringCommitment::create([
            'title' => 'TikTok PayLater',
            'kind' => 'bnpl_instalment',
            'provider' => 'TikTok PayLater',
            'account_id' => $tng->id,
            'category_id' => $shopping->id,
            'amount_sen' => 4990, // RM 49.90 / installment
            'due_day' => 15,
            'total_installments' => 3,
            'paid_installments' => 1,
            'status' => 'active',
        ]);

        RecurringCommitment::create([
            'title' => 'Unifi Fibre',
            'kind' => 'utility_bill',
            'provider' => 'Unifi',
            'account_id' => $maybank->id,
            'category_id' => $bills->id,
            'amount_sen' => 12900, // RM 129.00
            'due_day' => 5,
            'total_installments' => null,
            'paid_installments' => 0,
            'status' => 'active',
        ]);

        RecurringCommitment::create([
            'title' => 'Netflix',
            'kind' => 'subscription',
            'account_id' => $maybank->id,
            'category_id' => $subscriptions->id,
            'amount_sen' => 2690, // RM 26.90
            'due_day' => 20,
            'total_installments' => null,
            'paid_installments' => 0,
            'status' => 'active',
        ]);

        RecurringCommitment::create([
            'title' => 'Gym Membership',
            'kind' => 'subscription',
            'account_id' => $maybank->id,
            'category_id' => $health->id,
            'amount_sen' => 15000, // RM 150.00
            'due_day' => 1,
            'total_installments' => null,
            'paid_installments' => 0,
            'status' => 'active',
        ]);
    }
}
