<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\GoodsReceipt;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ReceiptItem;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use Database\Seeders\SalesSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class SalesTest extends TestCase
{
    use RefreshDatabase;

    public function test_completed_sales_link_customers_staff_products_payments_and_returns(): void
    {
        $this->seed();

        $sale = Sale::query()->where('sale_number', 'DEMO-001')->sole();
        $item = $sale->saleItems()->sole();
        $payment = $sale->payments()->sole();
        $return = $item->saleReturns()->sole();

        $this->assertSame(Sale::COMPLETED, $sale->status);
        $this->assertTrue($sale->completed_at->greaterThanOrEqualTo($sale->sale_date));
        $this->assertTrue($sale->customer->sales->contains($sale));
        $this->assertSame('staff@example.test', $sale->user->email);
        $this->assertTrue($sale->user->sales->contains($sale));
        $this->assertTrue($item->sale->is($sale));
        $this->assertSame('FAN-01', $item->product->sku);
        $this->assertTrue($item->product->saleItems->contains($item));
        $this->assertSame(3, $item->quantity);
        $this->assertSame('1299.00', $item->unit_price);
        $this->assertSame('3897.00', $payment->amount);
        $this->assertSame(Payment::CASH, $payment->method);
        $this->assertNull($payment->reference_no);
        $this->assertTrue($payment->sale->is($sale));
        $this->assertTrue($payment->user->is($sale->user));
        $this->assertTrue($sale->user->payments->contains($payment));
        $this->assertTrue($return->saleItem->is($item));
        $this->assertTrue($return->user->is($sale->user));
        $this->assertTrue($sale->user->saleReturns->contains($return));
        $this->assertTrue($return->returned_at->isAfter($payment->paid_at));
        $this->assertSame('1299.00', $return->refund_amount);
        $this->assertSame(1, $return->restock_qty);
        $this->assertSame(9, $item->product->stockOnHand());
    }

    public function test_walk_in_order_uses_the_sale_prices_and_line_discount_without_a_customer(): void
    {
        $this->seed();
        $sale = Sale::query()->whereNull('customer_id')->sole();

        $sale->saleItems()->firstOrFail()->product->update(['selling_price' => '999.99']);

        $this->assertNull($sale->customer);
        $this->assertSame(Sale::PICKUP, $sale->fulfillment);
        $this->assertNull($sale->delivery_address);
        $this->assertCount(2, $sale->saleItems);
        $this->assertSame('319.00', $sale->total());
        $this->assertSame('319.00', $sale->payments()->sole()->amount);
    }

    public function test_delivery_keeps_its_address_and_payment_reference_after_customer_removal(): void
    {
        $this->seed();
        $sale = Sale::query()->where('sale_number', 'DEMO-003')->sole();
        $address = $sale->customer->address;

        $sale->customer->delete();
        $sale->refresh();

        $this->assertNull($sale->customer_id);
        $this->assertSame(Sale::DELIVERY, $sale->fulfillment);
        $this->assertSame($address, $sale->delivery_address);
        $this->assertSame(Payment::GCASH, $sale->payments->sole()->method);
        $this->assertSame('PAY-DEMO-003', $sale->payments->sole()->reference_no);
    }

    public function test_unpaid_draft_does_not_remove_stock(): void
    {
        $this->seed();

        $draft = Sale::query()->where('status', Sale::DRAFT)->sole();

        $this->assertNull($draft->completed_at);
        $this->assertCount(0, $draft->payments);
        $this->assertSame(7, $draft->saleItems()->sole()->product->stockOnHand());
    }

    public function test_reseeding_preserves_edits_and_archives_without_duplicating_transactions(): void
    {
        $this->travelTo(now('UTC')->setDate(2026, 12, 27)->startOfDay());
        $this->seed();
        $sale = Sale::query()->where('sale_number', 'DEMO-001')->sole();
        $this->travel(1)->day();
        $sale->delete();
        $customer = Customer::query()->firstOrFail();
        $customer->update(['name' => 'Edited Customer']);
        $edited = Sale::query()->where('sale_number', 'DEMO-011')->sole();
        $edited->update(['delivery_address' => 'Updated address']);
        $regular = Sale::factory()->completed()->for($customer)->create();

        $this->travel(45)->days();
        $this->seed();

        $this->assertDatabaseCount('customers', 10);
        $this->assertSame('Edited Customer', $customer->fresh()->name);
        $this->assertDatabaseCount('sales', 12);
        $this->assertDatabaseCount('sale_items', 12);
        $this->assertDatabaseCount('payments', 10);
        $this->assertDatabaseCount('sale_returns', 1);
        $this->assertSoftDeleted($sale);
        $this->assertTrue($sale->sale_date->equalTo($sale->fresh()->sale_date));
        $this->assertTrue($edited->sale_date->equalTo($edited->fresh()->sale_date));
        $this->assertSame('Updated address', $edited->fresh()->delivery_address);
        $this->assertTrue($regular->sale_date->equalTo($regular->fresh()->sale_date));
    }

    public function test_reseeding_leaves_staff_returns_and_modified_payments_on_their_original_dates(): void
    {
        $this->seed();
        $returned = Sale::query()->where('sale_number', 'DEMO-003')->sole();
        $edited = Sale::query()->where('sale_number', 'DEMO-004')->sole();
        $this->travel(1)->day();
        $return = SaleReturn::factory()->for($returned->saleItems()->sole())->create();
        $payment = $edited->payments()->sole();
        $payment->update(['reference_no' => 'Corrected reference']);

        $this->travel(60)->days();
        $this->seed(SalesSeeder::class);

        $this->assertTrue($returned->sale_date->equalTo($returned->fresh()->sale_date));
        $this->assertTrue($return->returned_at->equalTo($return->fresh()->returned_at));
        $this->assertTrue($edited->sale_date->equalTo($edited->fresh()->sale_date));
        $this->assertTrue($payment->paid_at->equalTo($payment->fresh()->paid_at));
        $this->assertSame('Corrected reference', $payment->fresh()->reference_no);
    }

    public function test_demo_dates_refresh_together_across_months_without_creating_future_transactions(): void
    {
        $this->travelTo(now('UTC')->setDate(2026, 12, 27)->startOfDay());
        $this->seed();
        $sale = Sale::query()->where('sale_number', 'DEMO-001')->sole();
        $payment = $sale->payments()->sole();
        $return = $sale->saleItems()->sole()->saleReturns()->sole();

        foreach (['2027-02-01', '2028-03-01'] as $day) {
            $today = now(Sale::STORE_TIMEZONE)->setDateFrom($day)->startOfDay()->toImmutable();
            $this->travelTo($today->utc());
            $this->seed(SalesSeeder::class);

            $sale->refresh();
            $this->assertSame($today->subDays(10)->toDateString(), $sale->sale_date->timezone(Sale::STORE_TIMEZONE)->toDateString());
            $this->assertTrue($sale->completed_at->equalTo($sale->sale_date->addMinutes(5)));
            $this->assertTrue($payment->fresh()->paid_at->equalTo($sale->completed_at));
            $this->assertTrue($return->fresh()->returned_at->equalTo($sale->sale_date->addDay()));
            $draft = Sale::query()->where('sale_number', 'DEMO-011')->sole();
            $this->assertTrue($draft->sale_date->equalTo(now()));
            $this->assertNull($draft->completed_at);
            $this->assertDatabaseCount('sales', 11);
            $this->assertDatabaseCount('payments', 10);
            $this->assertDatabaseCount('sale_returns', 1);
        }
    }

    public function test_archived_sales_and_products_keep_their_history_but_stop_affecting_stock(): void
    {
        $this->seed();
        $sale = Sale::query()->where('sale_number', 'DEMO-001')->sole();
        $item = $sale->saleItems()->sole();
        $payment = $sale->payments()->sole();
        $product = $item->product;

        $sale->delete();
        $product->delete();

        $this->assertTrue($item->fresh()->product->is($product));
        $this->assertTrue($item->fresh()->sale->is($sale));
        $this->assertTrue($payment->fresh()->sale->is($sale));
        $this->assertSame(11, $product->stockOnHand());
    }

    #[TestWith([0, 3, true])]
    #[TestWith([1, 4, true])]
    #[TestWith([2, 5, false])]
    public function test_only_restocked_units_raise_stock_and_clear_low_stock_above_the_threshold(
        int $restocked, int $expectedStock, bool $expectedAlert,
    ): void {
        $product = Product::factory()->create(['reorder_level' => 4]);
        ReceiptItem::factory()->for($product)->for(GoodsReceipt::factory()->posted())->create(['quantity' => 6]);
        ReceiptItem::factory()->for($product)->create(['quantity' => 25]);
        SaleItem::factory()->for($product)->for(Sale::factory()->state(['status' => Sale::CANCELLED]))->create();
        $item = SaleItem::factory()->for($product)->for(Sale::factory()->completed())->create(['quantity' => 3]);

        SaleReturn::factory()->for($item)->create(['quantity' => 2, 'restock_qty' => $restocked]);

        $this->assertSame($expectedStock, $product->stockOnHand());
        $this->assertSame($expectedAlert, $product->isLowStock());
    }

    public function test_sale_numbers_remain_unique_after_archiving(): void
    {
        $sale = Sale::factory()->walkIn()->create();
        $sale->delete();

        $this->expectException(UniqueConstraintViolationException::class);
        Sale::factory()->create(['sale_number' => $sale->sale_number]);
    }

    public function test_sale_items_require_an_existing_product(): void
    {
        $this->expectException(QueryException::class);
        SaleItem::factory()->create(['product_id' => 99999]);
    }

    public function test_payments_cannot_point_to_a_missing_sale(): void
    {
        $this->expectException(QueryException::class);
        Payment::factory()->create(['sale_id' => 99999]);
    }

    public function test_returned_items_cannot_be_removed_from_sale_history(): void
    {
        $return = SaleReturn::factory()->create();

        $this->expectException(QueryException::class);
        $return->saleItem->delete();
    }
}
