<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
    /**
     * Danh sách sản phẩm thật theo danh mục; các cột còn lại (MinStock, Description) lấy từ ProductFactory.
     *
     * @return void
     */
    public function run()
    {
        // [Tên, Đơn vị, Giá nhập]
        $products = [
            "Điện thoại" => [
                ["iPhone 15 128GB", "Chiếc", 18500000],
                ["iPhone 15 Pro Max 256GB", "Chiếc", 28900000],
                ["iPhone 14 128GB", "Chiếc", 15200000],
                ["Samsung Galaxy S24 Ultra", "Chiếc", 26500000],
                ["Samsung Galaxy A55", "Chiếc", 8700000],
                ["Samsung Galaxy Z Flip 5", "Chiếc", 17900000],
                ["Xiaomi Redmi Note 13", "Chiếc", 4300000],
                ["OPPO Reno 11", "Chiếc", 9100000],
                ["Vivo V30", "Chiếc", 10200000],
            ],
            "Laptop" => [
                ["MacBook Air M2 13 inch", "Chiếc", 22500000],
                ["MacBook Pro 14 M3", "Chiếc", 38900000],
                ["Dell Inspiron 15 3530", "Chiếc", 14800000],
                ["Dell XPS 13 Plus", "Chiếc", 35500000],
                ["Asus Zenbook 14 OLED", "Chiếc", 19900000],
                ["Asus TUF Gaming F15", "Chiếc", 18200000],
                ["Lenovo ThinkPad E14 Gen 5", "Chiếc", 17600000],
                ["HP Pavilion 15", "Chiếc", 15300000],
                ["Acer Aspire 7", "Chiếc", 14100000],
            ],
            "Máy tính bảng" => [
                ["iPad Gen 10 64GB", "Chiếc", 8900000],
                ["iPad Air M2 128GB", "Chiếc", 15900000],
                ["Samsung Galaxy Tab S9", "Chiếc", 16800000],
                ["Xiaomi Pad 6", "Chiếc", 6900000],
            ],
            "Màn hình" => [
                ["Dell UltraSharp U2424H 24 inch", "Chiếc", 5200000],
                ["LG 27UP850 27 inch 4K", "Chiếc", 8900000],
                ["Samsung Odyssey G5 27 inch", "Chiếc", 6100000],
                ["Asus ProArt PA248QV", "Chiếc", 5600000],
                ["ViewSonic VA2432", "Chiếc", 2300000],
            ],
            "Phụ kiện" => [
                ["Tai nghe AirPods Pro 2", "Chiếc", 4900000],
                ["Tai nghe Sony WH-1000XM5", "Chiếc", 6800000],
                ["Sạc nhanh Anker 65W", "Cái", 750000],
                ["Cáp USB-C Ugreen 1m", "Cái", 120000],
                ["Chuột Logitech MX Master 3S", "Cái", 2100000],
                ["Chuột Logitech G102", "Cái", 350000],
                ["Bàn phím cơ Akko 3087", "Cái", 1200000],
                ["Bàn phím Logitech K380", "Cái", 650000],
                ["Pin dự phòng Xiaomi 20000mAh", "Cái", 480000],
                ["Ốp lưng iPhone 15 silicon", "Cái", 90000],
                ["Balo laptop Tomtoc 15 inch", "Cái", 950000],
            ],
            "Thiết bị mạng" => [
                ["Router TP-Link Archer AX55", "Cái", 1650000],
                ["Bộ phát Wifi Mesh Deco X20 (3 pack)", "Bộ", 4200000],
                ["Switch TP-Link 8 port", "Cái", 380000],
                ["Router Asus RT-AX86U", "Cái", 5300000],
                ["Cáp mạng Cat6 hộp 305m", "Hộp", 1450000],
            ],
        ];

        $index = 1;
        foreach ($products as $categoryName => $items) {
            $categoryId = Category::where("Name", $categoryName)->value("Id");

            foreach ($items as [$name, $unit, $importPrice]) {
                Product::factory()->create([
                    "Code" => "SP" . str_pad($index++, 4, "0", STR_PAD_LEFT),
                    "Name" => $name,
                    "Unit" => $unit,
                    "ImportPrice" => $importPrice,
                    "SalePrice" => round($importPrice * 1.15, -4),
                    "FK_Category" => $categoryId,
                ]);
            }
        }
    }
}
