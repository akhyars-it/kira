<?php

use App\Models\Account;
use App\Services\CategoryCatalogService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->addAccountGroups();
        $this->removeUnusedCash();

        if (! Schema::hasColumn('categories', 'sort_order')) {
            Schema::table('categories', function (Blueprint $table) {
                $table->integer('sort_order')->default(0);
            });
        }

        app(CategoryCatalogService::class)->sync();
    }

    /**
     * Categories and the removed cash account are data, so only the columns are undone.
     */
    public function down(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->dropColumn('account_group');
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn('sort_order');
        });
    }

    private function addAccountGroups(): void
    {
        // Backfill only once, so a later run never overrides what the user chose.
        if (Schema::hasColumn('accounts', 'account_group')) {
            return;
        }

        Schema::table('accounts', function (Blueprint $table) {
            $table->string('account_group', 16)->default('spending');
        });

        DB::table('accounts')
            ->where('count_in_available_funds', false)
            ->orWhereIn('institution', Account::SAVINGS_INSTITUTIONS)
            ->update(['account_group' => 'savings', 'count_in_available_funds' => false]);
    }

    private function removeUnusedCash(): void
    {
        DB::table('accounts')
            ->where(fn ($query) => $query->where('name', 'Cash')->orWhere('institution', 'cash'))
            ->whereNotExists(fn ($query) => $query
                ->from('transactions')
                ->whereColumn('transactions.account_id', 'accounts.id')
                ->orWhereColumn('transactions.to_account_id', 'accounts.id'))
            ->delete();
    }
};
