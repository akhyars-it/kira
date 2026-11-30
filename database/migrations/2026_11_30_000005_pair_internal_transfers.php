<?php

use App\Services\SelfTransferKeywords;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            // When a bank alert for that side of a transfer was accounted for, so one
            // transfer never swallows two alerts from the same side.
            $table->timestamp('from_alerted_at')->nullable();
            $table->timestamp('to_alerted_at')->nullable();
        });

        Schema::table('notification_logs', function (Blueprint $table) {
            $table->unsignedBigInteger('transaction_id')->nullable();
            $table->boolean('self_transfer')->default(false);
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->text('value');
        });

        DB::table('settings')->insert([
            'key' => SelfTransferKeywords::KEY,
            'value' => json_encode(SelfTransferKeywords::DEFAULTS),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');

        Schema::table('notification_logs', function (Blueprint $table) {
            $table->dropColumn(['transaction_id', 'self_transfer']);
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->dropColumn(['from_alerted_at', 'to_alerted_at']);
        });
    }
};
