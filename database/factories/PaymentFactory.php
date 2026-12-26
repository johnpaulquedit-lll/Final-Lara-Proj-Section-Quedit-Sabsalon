<?php

namespace Database\Factories;

use App\Models\Payment;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sale_id' => Sale::factory()->completed(),
            'user_id' => User::factory(),
            'method' => Payment::CASH,
            'amount' => fake()->randomFloat(2, 1, 5000),
            'reference_no' => null,
            'paid_at' => now(),
        ];
    }
}
