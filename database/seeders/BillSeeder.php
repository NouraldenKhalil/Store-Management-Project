<?php

namespace Database\Seeders;

use App\Enums\BillStatus;
use App\Enums\BillType;
use App\Models\Bill;
use App\Models\Contact;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class BillSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Bill::factory()->count(20)->create();
    }
}
