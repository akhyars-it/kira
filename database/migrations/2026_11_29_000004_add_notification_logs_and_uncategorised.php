<?php

use App\Services\CategoryCatalogService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_logs', function (Blueprint $table) {
            $table->id();
            $table->string('package_name')->nullable();
            $table->text('raw_text');
            $table->string('status', 16);
            $table->string('matched_account')->nullable();
            $table->bigInteger('amount_sen')->nullable();
            // Android's post time in milliseconds, used to spot a notification being reposted.
            $table->bigInteger('posted_at_ms')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        Schema::table('transactions', function (Blueprint $table) {
            // Which way a balance adjustment moved its account.
            $table->string('adjustment_flow', 3)->nullable();
        });

        // Adds the "Uncategorised" categories without disturbing anything linked.
        app(CategoryCatalogService::class)->sync();
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropColumn('adjustment_flow');
        });

        Schema::dropIfExists('notification_logs');
    }
};
