<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adding a foreign key makes SQLite rebuild the table. Rebuilding "ious" with foreign
     * keys on would null the links pointing at it, and they can only be switched off
     * outside a transaction.
     */
    public $withinTransaction = false;

    public function up(): void
    {
        $this->withoutForeignKeys(function () {
            Schema::table('ious', function (Blueprint $table) {
                $table->foreignId('settlement_account_id')->nullable()->constrained('accounts')->nullOnDelete();
            });

            Schema::table('transactions', function (Blueprint $table) {
                $table->foreignId('iou_id')->nullable()->constrained('ious')->nullOnDelete();
                // Which way an IOU entry moved its single account, so it can be reversed exactly.
                $table->string('iou_flow', 3)->nullable();
            });
        });
    }

    public function down(): void
    {
        $this->withoutForeignKeys(function () {
            Schema::table('transactions', function (Blueprint $table) {
                $table->dropConstrainedForeignId('iou_id');
                $table->dropColumn('iou_flow');
            });

            Schema::table('ious', function (Blueprint $table) {
                $table->dropConstrainedForeignId('settlement_account_id');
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
};
