<?php

namespace Tests\Feature;

use App\Models\GoodsReceipt;
use App\Models\Product;
use App\Models\ReceiptItem;
use App\Models\StockAdjustment;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_products_link_to_their_catalog_and_inventory_history(): void
    {
        $this->seed();

        $fan = Product::query()->where('sku', 'FAN-01')->firstOrFail();
        $line = $fan->receiptItems()->sole();
        $receipt = $line->goodsReceipt;
        $adjustment = $fan->stockAdjustments()->sole();

        $this->assertTrue($fan->is_active);
        $this->assertSame('1299.00', $fan->selling_price);
        $this->assertSame('Cool Breeze', $fan->brand->name);
        $this->assertSame('Appliances', $fan->category->name);
        $this->assertSame('PC', $fan->unit->code);
        $this->assertTrue($fan->brand->products->contains($fan));
        $this->assertTrue($fan->category->products->contains($fan));
        $this->assertTrue($fan->unit->products->contains($fan));

        $this->assertSame(12, $line->quantity);
        $this->assertSame('950.00', $line->unit_cost);
        $this->assertSame(GoodsReceipt::POSTED, $receipt->status);
        $this->assertTrue($receipt->posted_at->greaterThanOrEqualTo($receipt->received_at));
        $this->assertTrue($receipt->supplier->goodsReceipts->contains($receipt));
        $this->assertTrue($receipt->user->goodsReceipts->contains($receipt));
        $this->assertSame('staff@example.test', $receipt->user->email);
        $this->assertSame(-1, $adjustment->qty_change);
        $this->assertTrue($adjustment->user->stockAdjustments->contains($adjustment));
        $this->assertTrue($adjustment->user->is($receipt->user));
    }

    public function test_demo_receipts_include_a_draft_with_no_posting_time(): void
    {
        $this->seed();

        $draft = GoodsReceipt::query()->where('status', GoodsReceipt::DRAFT)->sole();

        $this->assertNull($draft->posted_at);
        $this->assertSame('CORD-01', $draft->receiptItems()->sole()->product->sku);
    }

    public function test_reseeding_preserves_catalog_edits_and_does_not_duplicate_deliveries_or_adjustments(): void
    {
        $this->seed();
        $fan = Product::query()->where('sku', 'FAN-01')->firstOrFail();
        $fan->update(['selling_price' => '1399.50']);
        $hooks = Product::query()->where('sku', 'HOOK-01')->firstOrFail();
        $hooks->delete();

        $this->seed();

        $this->assertDatabaseCount('products', 10);
        $this->assertDatabaseCount('suppliers', 2);
        $this->assertDatabaseCount('goods_receipts', 3);
        $this->assertDatabaseCount('receipt_items', 11);
        $this->assertDatabaseCount('stock_adjustments', 1);
        $this->assertSame('1399.50', $fan->fresh()->selling_price);
        $this->assertSoftDeleted($hooks);
    }

    public function test_archived_products_remain_accessible_from_historical_records(): void
    {
        $item = ReceiptItem::factory()->for(GoodsReceipt::factory()->posted())->create();
        $product = $item->product;
        $adjustment = StockAdjustment::factory()->for($product)->create();

        $product->delete();

        $this->assertNull(Product::query()->find($product->id));
        $this->assertTrue($item->fresh()->product->is($product));
        $this->assertTrue($adjustment->fresh()->product->is($product));
    }

    public function test_removing_a_brand_keeps_its_products_in_the_catalog(): void
    {
        $product = Product::factory()->create();

        $product->brand->delete();

        $this->assertModelExists($product);
        $this->assertNull($product->fresh()->brand_id);
    }

    public function test_products_cannot_reuse_an_existing_sku(): void
    {
        $product = Product::factory()->create();

        $this->expectException(UniqueConstraintViolationException::class);
        Product::factory()->create(['sku' => $product->sku]);
    }
}
