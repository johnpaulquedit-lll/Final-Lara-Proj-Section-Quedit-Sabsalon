<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Sale>
 */
class SaleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'user_id' => User::factory(),
            'sale_number' => fake()->unique()->numerify('SALE-#######'),
            'status' => Sale::DRAFT,
            'fulfillment' => Sale::PICKUP,
            'delivery_address' => null,
            'sale_date' => now(),
            'completed_at' => null,
        ];
    }

    public function completed(): static
    {
        return $this->state(fn (): array => [
            'status' => Sale::COMPLETED,
            'completed_at' => now(),
        ]);
    }

    public function walkIn(): static
    {
        return $this->state(['customer_id' => null]);
    }
}
