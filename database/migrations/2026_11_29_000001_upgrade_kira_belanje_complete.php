<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * SQLite rebuilds a table to change a column. Foreign keys can only be switched off
     * outside a transaction, and leaving them on would null every linked row during the
     * rebuild, so this migration opens its own transaction after disabling them.
     */
    public $withinTransaction = false;

    private const ACCOUNT_BACKFILL = [
        'Maybank MAE' => ['mae', 'obsidian'],
        'TNG eWallet' => ['tng', 'midnight'],
        'Cash' => ['cash', 'emerald'],
    ];

    public function up(): void
    {
        $this->withoutForeignKeys(function () {
            $this->upgradeAccounts();
            $this->upgradeCommitments();
            $this->upgradeBudgets();
            $this->createGoalsAndIous();
            $this->upgradeTransactions();
        });
    }

    public function down(): void
    {
        $this->withoutForeignKeys(function () {
            Schema::table('transactions', function (Blueprint $table) {
                $table->dropConstrainedForeignId('savings_goal_id');
                $table->dropColumn('payment_method');
            });

            Schema::dropIfExists('ious');
            Schema::dropIfExists('savings_goals');

            DB::statement('DROP INDEX IF EXISTS budgets_overall_month_unique');
            DB::table('budgets')->whereNull('category_id')->delete();

            DB::table('recurring_commitments')->where('kind', 'bnpl_instalment')->update(['kind' => 'bnpl_loan']);
            DB::table('recurring_commitments')
                ->whereNotIn('kind', ['bnpl_loan', 'subscription'])
                ->update(['kind' => 'bill']);

            Schema::table('recurring_commitments', function (Blueprint $table) {
                $table->dropColumn([
                    'provider',
                    'billing_cycle',
                    'principal_total_sen',
                    'remaining_balance_sen',
                    'credit_limit_sen',
                    'first_payment_sen',
                    'auto_record',
                ]);
            });

            Schema::table('accounts', function (Blueprint $table) {
                $table->dropColumn('card_theme');
            });
        });
    }

    private function withoutForeignKeys(Closure $changes): void
    {
        Schema::disableForeignKeyConstraints();

        try {
            DB::transaction($changes);
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }

    private function upgradeAccounts(): void
    {
        // The first three columns already exist where the earlier card migration ran.
        $missing = fn (string $column) => ! Schema::hasColumn('accounts', $column);

        Schema::table('accounts', function (Blueprint $table) use ($missing) {
            if ($missing('institution')) {
                $table->string('institution', 24)->nullable();
            }

            if ($missing('card_theme')) {
                $table->string('card_theme', 24)->default('obsidian');
            }

            if ($missing('count_in_available_funds')) {
                $table->boolean('count_in_available_funds')->default(true);
            }

            if ($missing('sort_order')) {
                $table->integer('sort_order')->default(0);
            }
        });

        foreach (self::ACCOUNT_BACKFILL as $name => [$institution, $theme]) {
            DB::table('accounts')->where('name', $name)->whereNull('institution')->update(['institution' => $institution]);
            DB::table('accounts')->where('name', $name)->update(['card_theme' => $theme]);
        }
    }

    private function upgradeCommitments(): void
    {
        // Replaces the enum, and its CHECK constraint, with a free string validated by the app.
        Schema::table('recurring_commitments', function (Blueprint $table) {
            $table->string('kind', 32)->change();
        });

        Schema::table('recurring_commitments', function (Blueprint $table) {
            $table->string('provider', 64)->nullable();
            $table->string('billing_cycle', 16)->default('monthly');
            $table->bigInteger('principal_total_sen')->nullable();
            $table->bigInteger('remaining_balance_sen')->nullable();
            $table->bigInteger('credit_limit_sen')->nullable();
            $table->bigInteger('first_payment_sen')->nullable();
            $table->boolean('auto_record')->default(true);
        });

        DB::table('recurring_commitments')->where('kind', 'bill')->update(['kind' => 'utility_bill']);
        DB::table('recurring_commitments')->where('kind', 'bnpl_loan')->update(['kind' => 'bnpl_instalment']);
    }

    private function upgradeBudgets(): void
    {
        Schema::table('budgets', function (Blueprint $table) {
            $table->unsignedBigInteger('category_id')->nullable()->change();
        });

        // SQLite treats NULLs as distinct, so the overall cap needs its own unique index.
        DB::statement('CREATE UNIQUE INDEX budgets_overall_month_unique ON budgets (month) WHERE category_id IS NULL');
    }

    private function createGoalsAndIous(): void
    {
        Schema::create('savings_goals', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('icon', 32)->default('flag');
            $table->bigInteger('target_sen');
            $table->bigInteger('saved_sen')->default(0);
            $table->bigInteger('monthly_target_sen')->nullable();
            $table->date('deadline')->nullable();
            $table->string('status', 16)->default('active');
            $table->timestamps();
        });

        Schema::create('ious', function (Blueprint $table) {
            $table->id();
            $table->string('direction', 16);
            $table->string('person_name');
            $table->string('note')->nullable();
            $table->bigInteger('amount_sen');
            $table->foreignId('account_id')->nullable()->constrained()->nullOnDelete();
            $table->date('occurred_on');
            $table->date('due_on')->nullable();
            $table->boolean('is_settled')->default(false);
            $table->date('settled_on')->nullable();
            $table->timestamps();
        });
    }

    private function upgradeTransactions(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->string('payment_method', 16)->default('qr');
            // Lets a deleted contribution give the money back to its goal.
            $table->foreignId('savings_goal_id')->nullable()->constrained()->nullOnDelete();
        });
    }
};
