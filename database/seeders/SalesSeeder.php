<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SalesSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            return;
        }

        DB::transaction(function (): void {
            $staff = User::query()->where('email', 'staff@example.test')->firstOrFail();
            $customers = $this->seedCustomers();
            $firstSale = CarbonImmutable::parse('2026-12-03 10:00:00');

            $orders = [
                [$customers[0], Sale::PICKUP, Payment::CASH, [['FAN-01', 3, '0.00']]],
                [null, Sale::PICKUP, Payment::CASH, [['BATT-01', 2, '0.00'], ['BULB-01', 1, '9.00']]],
                [$customers[1], Sale::DELIVERY, Payment::GCASH, [['RICE-01', 1, '0.00']]],
                [$customers[2], Sale::PICKUP, Payment::CARD, [['KET-01', 1, '0.00']]],
                [$customers[3], Sale::DELIVERY, Payment::GCASH, [['IRON-01', 1, '0.00']]],
                [$customers[4], Sale::PICKUP, Payment::CASH, [['LAMP-01', 1, '0.00']]],
                [$customers[5], Sale::PICKUP, Payment::CASH, [['BULB-01', 2, '0.00']]],
                [$customers[6], Sale::DELIVERY, Payment::CARD, [['CORD-01', 1, '0.00']]],
                [$customers[7], Sale::PICKUP, Payment::CASH, [['FAN-02', 1, '0.00']]],
                [$customers[8], Sale::PICKUP, Payment::GCASH, [['HOOK-01', 2, '0.00']]],
                [$customers[9], Sale::DELIVERY, null, [['FAN-02', 2, '0.00']]],
            ];

            foreach ($orders as $index => [$customer, $fulfillment, $method, $items]) {
                $date = $firstSale->addDays($index);
                $number = sprintf('DEMO-%03d', $index + 1);
                $sale = Sale::withTrashed()->firstOrCreate(['sale_number' => $number], [
                    'customer_id' => $customer?->id,
                    'user_id' => $staff->id,
                    'status' => $method === null ? Sale::DRAFT : Sale::COMPLETED,
                    'fulfillment' => $fulfillment,
                    'delivery_address' => $fulfillment === Sale::DELIVERY ? $customer->address : null,
                    'sale_date' => $date,
                    'completed_at' => $method === null ? null : $date->addMinutes(5),
                ]);

                if (! $sale->wasRecentlyCreated) {
                    continue;
                }

                foreach ($items as [$sku, $quantity, $discount]) {
                    $product = Product::withTrashed()->where('sku', $sku)->firstOrFail();
                    $sale->saleItems()->create([
                        'product_id' => $product->id,
                        'quantity' => $quantity,
                        'unit_price' => $product->selling_price,
                        'line_discount' => $discount,
                    ]);
                }

                if ($method === null) {
                    continue;
                }

                $sale->payments()->create([
                    'user_id' => $staff->id,
                    'method' => $method,
                    'amount' => $sale->total(),
                    'reference_no' => $method === Payment::CASH ? null : "PAY-{$number}",
                    'paid_at' => $sale->completed_at,
                ]);

                if ($number === 'DEMO-001') {
                    $fan = $sale->saleItems->sole();
                    $fan->saleReturns()->create([
                        'user_id' => $staff->id,
                        'quantity' => 1,
                        'restock_qty' => 1,
                        'refund_amount' => $fan->unit_price,
                        'refund_method' => $method,
                        'reason' => 'Unopened fan returned in good condition',
                        'returned_at' => $date->addDay(),
                    ]);
                }
            }
        });
    }

    /** @return list<Customer> */
    private function seedCustomers(): array
    {
        $names = [
            'Ana Reyes', 'Paolo Garcia', 'Nina Flores', 'Marco Santos', 'Cora Ramos',
            'Luis Mendoza', 'Sara Bautista', 'Leo Tan', 'Maya Cruz', 'Diego Perez',
        ];

        $customers = [];
        foreach ($names as $index => $name) {
            $number = $index + 1;
            $customers[] = Customer::query()->firstOrCreate(
                ['email' => "customer-{$number}@example.test"],
                ['name' => $name, 'address' => "{$number} Mabini Street, Butuan City"],
            );
        }

        return $customers;
    }
}
