<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->string('institution', 24)->nullable();
            $table->boolean('count_in_available_funds')->default(true);
            $table->integer('sort_order')->default(0);
        });

        $institutions = [
            'Maybank MAE' => 'mae',
            'TNG eWallet' => 'tng',
            'Cash' => 'cash',
        ];

        foreach ($institutions as $name => $institution) {
            DB::table('accounts')
                ->where('name', $name)
                ->update(['institution' => $institution]);
        }
    }

    public function down(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->dropColumn(['institution', 'count_in_available_funds', 'sort_order']);
        });
    }
};
