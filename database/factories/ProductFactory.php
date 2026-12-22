<?php

namespace Database\Factories;

use App\Models\Category;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Product>
 */
class ProductFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array
     */
    public function definition()
    {
        $importPrice = $this->faker->numberBetween(5, 500) * 10000;

        return [
            "Code" => "SP" . $this->faker->unique()->numerify("####"),
            "Name" => "Sản phẩm " . $this->faker->unique()->numerify("###"),
            "Unit" => $this->faker->randomElement(["Cái", "Chiếc", "Hộp", "Bộ"]),
            "ImportPrice" => $importPrice,
            // giá bán = giá nhập + 10% đến 40%, làm tròn nghìn đồng
            "SalePrice" => round($importPrice * $this->faker->randomFloat(2, 1.1, 1.4), -3),
            "MinStock" => $this->faker->randomElement([5, 10, 15, 20]),
            "Description" => $this->faker->sentence(10),
            "FK_Category" => Category::factory(),
        ];
    }
}
