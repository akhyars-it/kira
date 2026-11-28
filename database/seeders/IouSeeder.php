<?php

namespace Database\Seeders;

use App\Models\Iou;
use Illuminate\Database\Seeder;

class IouSeeder extends Seeder
{
    /**
     * Sample data for local development: php artisan db:seed --class=IouSeeder
     */
    public function run(): void
    {
        Iou::factory()->count(3)->create();
    }
}
