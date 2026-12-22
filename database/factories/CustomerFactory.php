<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Customer>
 */
class CustomerFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array
     */
    public function definition()
    {
        return [
            "Code" => "KH" . $this->faker->unique()->numerify("####"),
            "Name" => $this->faker->name(),
            "Phone" => $this->faker->numerify("09########"),
            "Email" => $this->faker->unique()->safeEmail(),
            "Address" => $this->faker->address(),
        ];
    }
}
