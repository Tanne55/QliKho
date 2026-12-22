<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\Supplier;
use Illuminate\Database\Seeder;

class PartnerSeeder extends Seeder
{
    /**
     * Nhà cung cấp và khách hàng.
     *
     * @return void
     */
    public function run()
    {
        Supplier::factory(10)->create();
        Customer::factory(30)->create();
    }
}
