<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\Category;
use App\Models\GoodsReceipt;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class InventorySeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $staff = User::query()->where('email', 'staff@example.test')->firstOrFail();
            $products = $this->seedProducts();

            $applianceSupplier = Supplier::query()->firstOrCreate(
                ['name' => 'North Bay Appliances'],
                ['contact_person' => 'Mia Cruz', 'email' => 'orders@northbay.example.test'],
            );
            $supplyStore = Supplier::query()->firstOrCreate(
                ['name' => 'Riverbend Home Supplies'],
                ['contact_person' => 'Joel Reyes', 'email' => 'sales@riverbend.example.test'],
            );

            $this->seedReceipt($applianceSupplier, $staff, 'NB-1001', '2026-12-01 09:00:00', [
                [$products['FAN-01'], 12, '950.00'],
                [$products['FAN-02'], 8, '650.00'],
                [$products['RICE-01'], 6, '810.00'],
                [$products['KET-01'], 10, '480.00'],
                [$products['IRON-01'], 4, '510.00'],
            ], postedAt: '2026-12-01 09:15:00');

            $this->seedReceipt($supplyStore, $staff, 'RB-2001', '2026-12-02 10:00:00', [
                [$products['LAMP-01'], 8, '265.50'],
                [$products['BULB-01'], 20, '95.00'],
                [$products['CORD-01'], 3, '230.00'],
                [$products['BATT-01'], 25, '58.50'],
                [$products['HOOK-01'], 15, '32.00'],
            ], postedAt: '2026-12-02 10:30:00');

            $this->seedReceipt($supplyStore, $staff, 'RB-2002', '2026-12-05 08:00:00', [
                [$products['CORD-01'], 10, '225.00'],
            ]);

            $products['FAN-01']->stockAdjustments()->firstOrCreate(
                ['adjusted_at' => '2026-12-04 15:30:00'],
                ['user_id' => $staff->id, 'qty_change' => -1, 'reason' => 'Damaged fan blade'],
            );
        });
    }

    /** @return array<string, Product> */
    private function seedProducts(): array
    {
        $breeze = Brand::query()->firstOrCreate(['name' => 'Cool Breeze']);
        $hearth = Brand::query()->firstOrCreate(['name' => 'Hearth Home']);
        $spark = Brand::query()->firstOrCreate(['name' => 'Spark Electric']);

        $appliances = Category::query()->firstOrCreate(['name' => 'Appliances']);
        $lighting = Category::query()->firstOrCreate(['name' => 'Lighting']);
        $electrical = Category::query()->firstOrCreate(['name' => 'Electrical Supplies']);
        $hardware = Category::query()->firstOrCreate(['name' => 'Hardware']);

        $piece = Unit::query()->firstOrCreate(['code' => 'PC'], ['name' => 'Piece']);
        $pack = Unit::query()->firstOrCreate(['code' => 'PACK'], ['name' => 'Pack']);
        $set = Unit::query()->firstOrCreate(['code' => 'SET'], ['name' => 'Set']);

        $catalog = [
            'FAN-01' => ['Stand Fan', $breeze, $appliances, $piece, 'SF-16', '1299.00', 4],
            'FAN-02' => ['Desk Fan', $breeze, $appliances, $piece, 'DF-12', '899.00', 3],
            'RICE-01' => ['Rice Cooker', $hearth, $appliances, $piece, 'RC-18', '1150.00', 2],
            'KET-01' => ['Electric Kettle', $hearth, $appliances, $piece, 'EK-17', '695.00', 3],
            'IRON-01' => ['Dry Iron', $hearth, $appliances, $piece, 'DI-10', '750.00', 2],
            'LAMP-01' => ['LED Desk Lamp', $spark, $lighting, $piece, 'DL-05', '399.50', 3],
            'BULB-01' => ['LED Bulbs, 2 Pack', $spark, $lighting, $pack, 'LED-09', '149.00', 5],
            'CORD-01' => ['Extension Cord', $spark, $electrical, $piece, 'EC-03', '349.00', 3],
            'BATT-01' => ['AA Batteries, 4 Pack', $spark, $electrical, $pack, null, '89.50', 8],
            'HOOK-01' => ['Wall Hook Set', null, $hardware, $set, null, '59.00', 5],
        ];

        $products = [];
        foreach ($catalog as $sku => [$name, $brand, $category, $unit, $model, $price, $reorderLevel]) {
            $products[$sku] = Product::withTrashed()->firstOrCreate(['sku' => $sku], [
                'name' => $name,
                'brand_id' => $brand?->id,
                'category_id' => $category->id,
                'unit_id' => $unit->id,
                'model' => $model,
                'selling_price' => $price,
                'reorder_level' => $reorderLevel,
            ]);
        }

        return $products;
    }

    /** @param list<array{Product, int, string}> $items */
    private function seedReceipt(
        Supplier $supplier,
        User $user,
        string $reference,
        string $receivedAt,
        array $items,
        ?string $postedAt = null,
    ): void {
        $receipt = $supplier->goodsReceipts()->firstOrCreate(['supplier_ref' => $reference], [
            'user_id' => $user->id,
            'status' => $postedAt === null ? GoodsReceipt::DRAFT : GoodsReceipt::POSTED,
            'received_at' => $receivedAt,
            'posted_at' => $postedAt,
        ]);

        foreach ($items as [$product, $quantity, $cost]) {
            $receipt->receiptItems()->firstOrCreate(
                ['product_id' => $product->id],
                ['quantity' => $quantity, 'unit_cost' => $cost],
            );
        }
    }
}
