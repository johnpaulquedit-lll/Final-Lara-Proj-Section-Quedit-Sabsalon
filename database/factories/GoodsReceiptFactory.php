<?php

namespace Database\Factories;

use App\Models\GoodsReceipt;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GoodsReceipt>
 */
class GoodsReceiptFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'supplier_id' => Supplier::factory(),
            'supplier_ref' => fake()->unique()->numerify('REF-######'),
            'status' => GoodsReceipt::DRAFT,
            'received_at' => now(),
            'posted_at' => null,
        ];
    }

    public function posted(): static
    {
        return $this->state(fn (): array => [
            'status' => GoodsReceipt::POSTED,
            'posted_at' => now(),
        ]);
    }
}
