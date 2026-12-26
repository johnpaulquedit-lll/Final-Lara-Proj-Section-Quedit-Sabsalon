<?php

namespace Database\Factories;

use App\Models\Payment;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SaleReturn>
 */
class SaleReturnFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sale_item_id' => SaleItem::factory()->for(Sale::factory()->completed()),
            'user_id' => User::factory(),
            'quantity' => 1,
            'restock_qty' => 0,
            'refund_amount' => '50.00',
            'refund_method' => Payment::CASH,
            'refund_ref' => null,
            'reason' => 'Damaged on arrival',
            'returned_at' => now(),
        ];
    }
}
