<?php

use App\Models\Account;
use App\Models\Category;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        Account::query()->firstOrCreate(
            ['name' => 'Maybank MAE'],
            [
                'type' => 'bank',
                'balance_sen' => 250000,
                'color' => '#FFC107',
                'is_archived' => false,
            ],
        );

        Account::query()->firstOrCreate(
            ['name' => 'TNG eWallet'],
            [
                'type' => 'ewallet',
                'balance_sen' => 8500,
                'color' => '#0066B3',
                'is_archived' => false,
            ],
        );

        Account::query()->firstOrCreate(
            ['name' => 'Cash'],
            [
                'type' => 'cash',
                'balance_sen' => 20000,
                'color' => '#0f172a',
                'is_archived' => false,
            ],
        );

        $categories = [
            ['name' => 'Food & Dining', 'kind' => 'expense', 'bucket' => 'needs', 'icon' => 'utensils'],
            ['name' => 'Transport', 'kind' => 'expense', 'bucket' => 'needs', 'icon' => 'car'],
            ['name' => 'Bills & Utilities', 'kind' => 'expense', 'bucket' => 'needs', 'icon' => 'zap'],
            ['name' => 'Shopping', 'kind' => 'expense', 'bucket' => 'wants', 'icon' => 'shopping-bag'],
            ['name' => 'Personal Care', 'kind' => 'expense', 'bucket' => 'wants', 'icon' => 'heart'],
            ['name' => 'Salary', 'kind' => 'income', 'bucket' => 'savings', 'icon' => 'wallet'],
        ];

        foreach ($categories as $category) {
            Category::query()->firstOrCreate(
                ['name' => $category['name'], 'kind' => $category['kind']],
                [
                    'bucket' => $category['bucket'],
                    'icon' => $category['icon'],
                ],
            );
        }
    }

    public function down(): void
    {
        Category::query()
            ->whereIn('name', [
                'Food & Dining',
                'Transport',
                'Bills & Utilities',
                'Shopping',
                'Personal Care',
                'Salary',
            ])
            ->delete();

        Account::query()
            ->whereIn('name', [
                'Maybank MAE',
                'TNG eWallet',
                'Cash',
            ])
            ->delete();
    }
};
