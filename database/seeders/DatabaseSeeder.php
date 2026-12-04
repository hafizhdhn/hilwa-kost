<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(DataAwalSeeder::class);

        if (config('hilwa.demo') || app()->environment('local')) {
            $this->call(DemoSeeder::class);
        }
    }
}
