<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name'); // e.g., Maybank MAE, TNG eWallet, Cash
            $table->enum('type', ['bank', 'ewallet', 'cash', 'credit']);
            $table->bigInteger('balance_sen')->default(0);
            $table->bigInteger('credit_limit_sen')->nullable();
            $table->string('color', 16)->default('#0f172a');
            $table->boolean('is_archived')->default(false);
            $table->timestamps();
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->enum('kind', ['expense', 'income']);
            $table->enum('bucket', ['needs', 'wants', 'savings'])->default('needs');
            $table->string('icon', 32)->default('tag');
            $table->timestamps();
        });

        Schema::create('budgets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->string('month', 7); // YYYY-MM
            $table->bigInteger('limit_sen');
            $table->timestamps();

            $table->unique(['category_id', 'month']);
        });

        Schema::create('recurring_commitments', function (Blueprint $table) {
            $table->id();
            $table->string('title'); // e.g., TikTok PayLater, Unifi, Gym
            $table->enum('kind', ['bill', 'subscription', 'bnpl_loan']);
            $table->foreignId('account_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->bigInteger('amount_sen');
            $table->unsignedTinyInteger('due_day'); // 1-31
            $table->unsignedSmallInteger('total_installments')->nullable(); // null = ongoing bill
            $table->unsignedSmallInteger('paid_installments')->default(0);
            $table->enum('status', ['active', 'paused', 'completed'])->default('active');
            $table->date('last_paid_date')->nullable();
            $table->timestamps();
        });

        Schema::create('import_batches', function (Blueprint $table) {
            $table->id();
            $table->string('filename');
            $table->enum('source_type', ['csv', 'pdf', 'notification']);
            $table->unsignedInteger('imported_count')->default(0);
            $table->unsignedInteger('skipped_duplicates')->default(0);
            $table->timestamps();
        });

        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->enum('type', ['expense', 'income', 'transfer']);
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('to_account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('recurring_commitment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('import_batch_id')->nullable()->constrained()->nullOnDelete();
            $table->bigInteger('amount_sen'); // always positive
            $table->string('merchant_or_note');
            $table->date('transacted_on');
            $table->enum('source', ['manual', 'csv_import', 'pdf_import', 'notification_parser'])->default('manual');
            $table->string('reference_hash', 64)->nullable()->unique();
            $table->timestamps();

            $table->index(['transacted_on', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transactions');
        Schema::dropIfExists('import_batches');
        Schema::dropIfExists('recurring_commitments');
        Schema::dropIfExists('budgets');
        Schema::dropIfExists('categories');
        Schema::dropIfExists('accounts');
    }
};
