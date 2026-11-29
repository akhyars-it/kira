<?php

namespace App\Services;

use App\Models\Budget;
use App\Models\Category;
use App\Models\RecurringCommitment;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;

/**
 * Keeps the category table matching Kira's fixed list without losing anything linked
 * to a category that is being replaced.
 */
class CategoryCatalogService
{
    /** Where captured alerts land until their merchant has been filed once. */
    public const UNCATEGORISED = 'Uncategorised';

    /**
     * Categories in display order, as [name, bucket, icon] with an optional fixed sort
     * order.
     *
     * @var array<string, list<array{0: string, 1: string, 2: string, 3?: int}>>
     */
    public const CATALOG = [
        'expense' => [
            ['Food & Dining', 'needs', 'utensils'],
            ['Transport', 'needs', 'car'],
            ['Shopping', 'wants', 'shopping-bag'],
            ['Bills & Utilities', 'needs', 'zap'],
            ['Health', 'needs', 'heart-pulse'],
            ['Entertainment', 'wants', 'film'],
            ['Education', 'needs', 'graduation-cap'],
            ['Gift', 'wants', 'gift'],
            ['Groceries', 'needs', 'shopping-cart'],
            ['Rent', 'needs', 'home'],
            ['Subscription', 'wants', 'repeat'],
            ['Travel', 'wants', 'plane'],
            ['Loans & BNPL', 'needs', 'credit-card'],
            ['Other', 'wants', 'tag'],
            [self::UNCATEGORISED, 'wants', 'tag', 99],
        ],
        'income' => [
            ['Salary', 'savings', 'briefcase'],
            ['Freelance', 'savings', 'laptop'],
            ['Investment', 'savings', 'trending-up'],
            ['Other', 'savings', 'coins'],
            [self::UNCATEGORISED, 'savings', 'tag', 99],
        ],
    ];

    /**
     * Replaced names and the category that takes over their records.
     */
    private const RENAMED = [
        'expense' => ['Personal Care' => 'Health'],
    ];

    /**
     * Safe to run any number of times.
     */
    public function sync(): void
    {
        DB::transaction(function () {
            $keep = [];

            foreach (self::CATALOG as $kind => $categories) {
                foreach ($categories as $position => $entry) {
                    [$name, $bucket, $icon] = $entry;

                    $category = Category::updateOrCreate(
                        ['name' => $name, 'kind' => $kind],
                        ['bucket' => $bucket, 'icon' => $icon, 'sort_order' => $entry[3] ?? $position + 1],
                    );
                    $keep[] = $category->id;

                    // Earlier seeding could create the same category twice.
                    Category::where('name', $name)
                        ->where('kind', $kind)
                        ->whereKeyNot($category->id)
                        ->get()
                        ->each(fn (Category $duplicate) => $this->merge($duplicate, $category));
                }
            }

            foreach (self::RENAMED as $kind => $names) {
                foreach ($names as $old => $new) {
                    $target = Category::where('name', $new)->where('kind', $kind)->firstOrFail();

                    Category::where('name', $old)
                        ->where('kind', $kind)
                        ->get()
                        ->each(fn (Category $legacy) => $this->merge($legacy, $target));
                }
            }

            // Anything else survives only while records still point at it.
            Category::whereKeyNot($keep)
                ->whereDoesntHave('transactions')
                ->whereDoesntHave('budgets')
                ->whereDoesntHave('recurringCommitments')
                ->delete();
        });
    }

    private function merge(Category $from, Category $into): void
    {
        Transaction::where('category_id', $from->id)->update(['category_id' => $into->id]);
        RecurringCommitment::where('category_id', $from->id)->update(['category_id' => $into->id]);

        foreach (Budget::where('category_id', $from->id)->get() as $budget) {
            $existing = Budget::where('category_id', $into->id)->where('month', $budget->month)->first();

            if ($existing === null) {
                $budget->update(['category_id' => $into->id]);

                continue;
            }

            // Only one cap per category and month, so the two are combined.
            $existing->update(['limit_sen' => $existing->limit_sen + $budget->limit_sen]);
            $budget->delete();
        }

        $from->delete();
    }
}
