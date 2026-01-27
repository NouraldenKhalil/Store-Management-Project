<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            ContactSeeder::class,
            CategorySeeder::class,
            UnitSeeder::class,
            ProductSeeder::class,
//            BillSeeder::class,
//            BillItemSeeder::class,
//            PaymentSeeder::class
        ]);
    }
}
