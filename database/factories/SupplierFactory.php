<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Supplier>
 */
class SupplierFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array
     */
    public function definition()
    {
        $types = ["Công ty TNHH", "Công ty Cổ phần", "Công ty TNHH MTV", "Doanh nghiệp tư nhân"];
        $fields = ["Thương mại", "Công nghệ", "Phân phối", "Xuất nhập khẩu", "Điện tử"];

        return [
            "Code" => "NCC" . $this->faker->unique()->numerify("###"),
            "Name" => $this->faker->randomElement($types) . " " . $this->faker->randomElement($fields) . " " . $this->faker->lastName() . " " . $this->faker->firstName(),
            "Phone" => $this->faker->numerify("02########"),
            "Email" => $this->faker->unique()->companyEmail(),
            "Address" => $this->faker->address(),
        ];
    }
}
