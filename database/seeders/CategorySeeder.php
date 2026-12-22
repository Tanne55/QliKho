<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        $categories = [
            ["Name" => "Điện thoại", "Description" => "Điện thoại di động các hãng"],
            ["Name" => "Laptop", "Description" => "Máy tính xách tay"],
            ["Name" => "Máy tính bảng", "Description" => "iPad, tablet Android"],
            ["Name" => "Màn hình", "Description" => "Màn hình máy tính"],
            ["Name" => "Phụ kiện", "Description" => "Tai nghe, sạc, cáp, chuột, bàn phím"],
            ["Name" => "Thiết bị mạng", "Description" => "Router, switch, bộ phát wifi"],
        ];

        foreach ($categories as $category) {
            Category::create($category);
        }
    }
}
