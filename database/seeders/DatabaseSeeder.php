<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * Model events stay on: stancl generates tenant IDs and fills tenant_id
     * through them.
     */
    public function run(): void
    {
        $this->call([
            DemoTenantSeeder::class,
        ]);
    }
}
