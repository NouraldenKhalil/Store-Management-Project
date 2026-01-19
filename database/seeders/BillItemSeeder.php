<?php

namespace Database\Seeders;

use App\Models\Bill_item;
use Illuminate\Database\Seeder;

class BillItemSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Bill_item::factory()->count(50)->create();
    }
}
