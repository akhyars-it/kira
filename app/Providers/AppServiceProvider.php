<?php

namespace App\Providers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);

        if (DB::getDriverName() === 'sqlite') {
            $database = DB::connection()->getDatabaseName();

            if (is_string($database) && $database !== '' && is_file($database)) {
                DB::statement('PRAGMA journal_mode=WAL;');
                DB::statement('PRAGMA foreign_keys=ON;');
                DB::statement('PRAGMA busy_timeout=5000;');
            }
        }
    }
}
