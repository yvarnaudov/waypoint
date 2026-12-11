<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Demo accounts share DemoSeeder::PASSWORD; never seed them in production.
        if (! app()->isProduction()) {
            $this->call(DemoSeeder::class);
        }
    }
}
