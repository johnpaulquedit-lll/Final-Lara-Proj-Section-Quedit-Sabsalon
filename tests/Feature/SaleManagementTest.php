<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\GoodsReceipt;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ReceiptItem;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class SaleManagementTest extends TestCase
{
    use RefreshDatabase;

    private function stockedProduct(int $quantity = 5): Product
    {
        $product = Product::factory()->create(['selling_price' => '10.00']);
        ReceiptItem::factory()->for($product)->for(GoodsReceipt::factory()->posted())->create(['quantity' => $quantity]);

        return $product;
    }

    #[TestWith(['GET', 'sales.index'])]
    #[TestWith(['GET', 'sales.create'])]
    #[TestWith(['POST', 'sales.store'])]
    #[TestWith(['GET', 'sales.show'])]
    #[TestWith(['GET', 'sales.edit'])]
    #[TestWith(['PATCH', 'sales.update'])]
    #[TestWith(['PATCH', 'sales.cancel'])]
    #[TestWith(['POST', 'sales.returns.store'])]
    #[TestWith(['DELETE', 'sales.destroy'])]
    public function test_guests_cannot_access_sales(string $method, string $route): void
    {
        $url = route($route, in_array($route, ['sales.index', 'sales.create', 'sales.store'], true) ? [] : [1]);
        $this->call($method, $url)->assertRedirectToRoute('login');
    }

    public function test_sale_form_lists_customers_and_available_catalog_products(): void
    {
        $this->actingAs(User::factory()->create());
        Customer::factory()->create(['name' => 'Ellen Santos']);
        Product::factory()->create(['name' => 'Stand Fan', 'sku' => 'FAN-01']);
        Product::factory()->create(['name' => 'Hidden product', 'is_active' => false]);
        Product::factory()->create(['name' => 'Deleted product'])->delete();

        $this->get(route('sales.index'))->assertOk()->assertSee(route('sales.create'));
        $this->get(route('sales.create'))->assertOk()->assertSeeText('Walk-in')->assertSeeText('Ellen Santos')
            ->assertSeeText('Stand Fan')->assertSeeText('FAN-01')->assertDontSeeText('Hidden product')
            ->assertDontSeeText('Deleted product');
    }

    public function test_sales_search_combines_receipt_number_or_customer_with_status_and_shows_the_count(): void
    {
        $this->seed();
        $this->actingAs(User::query()->where('email', 'staff@example.test')->sole());

        $this->get(route('sales.index', ['q' => 'DEMO', 'status' => 'draft']))
            ->assertOk()->assertSeeText('1 sale found')->assertSeeText('DEMO-011')->assertDontSeeText('DEMO-001');
        $this->get(route('sales.index', ['q' => 'Ana Reyes', 'status' => 'completed']))
            ->assertOk()->assertSeeText('1 sale found')->assertSeeText('DEMO-001')->assertDontSeeText('DEMO-011');
        $this->get(route('sales.index', ['q' => 'Ana Reyes', 'status' => 'draft']))
            ->assertOk()->assertSeeText('0 sales found')->assertSeeText('No sales match these filters.');
    }

    #[TestWith(['19.89'])]
    #[TestWith(['19.999'])]
    #[TestWith(['-1'])]
    public function test_invalid_or_insufficient_cash_does_not_create_a_sale_or_move_stock(string $cash): void
    {
        $product = $this->stockedProduct();
        $this->actingAs(User::factory()->create())->post(route('sales.store'), [
            'fulfillment' => Sale::PICKUP, 'status' => Sale::COMPLETED,
            'payment_method' => Payment::CASH, 'cash_received' => $cash,
            'items' => [['product_id' => $product->id, 'quantity' => 2, 'line_discount' => '0.10']],
        ])->assertSessionHasErrors('cash_received');

        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->assertSame(5, $product->stockOnHand());
    }

    #[TestWith(['19.90'])]
    #[TestWith(['50.00'])]
    public function test_cash_payment_records_only_the_discounted_sale_total(string $cash): void
    {
        $product = $this->stockedProduct();
        $this->actingAs(User::factory()->create())->post(route('sales.store'), [
            'fulfillment' => Sale::PICKUP, 'status' => Sale::COMPLETED,
            'payment_method' => Payment::CASH, 'cash_received' => $cash,
            'items' => [['product_id' => $product->id, 'quantity' => 2, 'line_discount' => '0.10']],
        ])->assertSessionHasNoErrors();

        $this->assertSame('19.90', Payment::query()->sole()->amount);
        $this->assertSame(3, $product->stockOnHand());
    }

    public function test_cash_input_is_ignored_for_drafts_and_non_cash_payments(): void
    {
        $product = $this->stockedProduct();
        $data = [
            'fulfillment' => Sale::PICKUP, 'cash_received' => '0.01',
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ];
        $this->actingAs(User::factory()->create())->post(route('sales.store'), $data + [
            'status' => Sale::DRAFT, 'payment_method' => Payment::CASH,
        ])->assertSessionHasNoErrors();
        $draft = Sale::query()->sole();
        $this->assertDatabaseCount('payments', 0);
        $this->assertSame(5, $product->stockOnHand());

        $this->patch(route('sales.update', $draft), $data + [
            'status' => Sale::COMPLETED, 'payment_method' => Payment::GCASH, 'reference_no' => 'GC-51',
        ])->assertSessionHasNoErrors();
        $this->assertSame('GC-51', $draft->payments()->sole()->reference_no);
        $this->assertSame(4, $product->stockOnHand());
    }

    public function test_staff_can_save_modify_and_complete_a_walk_in_draft_once_at_the_saved_price(): void
    {
        $staff = User::factory()->create();
        $fan = $this->stockedProduct();

        $response = $this->actingAs($staff)->post(route('sales.store'), [
            'fulfillment' => Sale::PICKUP, 'delivery_address' => 'Ignored address', 'status' => Sale::DRAFT,
            'items' => [
                ['product_id' => $fan->id, 'quantity' => 3],
            ],
            'payment_method' => 'cash', 'user_id' => 999, 'sale_number' => 'CLIENT',
        ]);

        $sale = Sale::query()->sole();
        $response->assertRedirectToRoute('sales.show', $sale)->assertSessionHas('success');
        $this->assertNotSame('CLIENT', $sale->sale_number);
        $this->assertTrue($sale->user->is($staff));
        $this->assertNull($sale->customer_id);
        $this->assertNull($sale->delivery_address);
        $this->assertNull($sale->completed_at);
        $this->assertSame('30.00', $sale->total());
        $this->assertSame(5, $fan->stockOnHand());
        $this->assertDatabaseCount('payments', 0);
        $this->get(route('sales.edit', $sale))->assertOk()->assertSeeText($sale->sale_number);

        $fan->update(['selling_price' => '88.00']);
        $payload = [
            'fulfillment' => Sale::PICKUP, 'status' => Sale::DRAFT, 'payment_method' => Payment::CASH,
            'items' => [['product_id' => $fan->id, 'quantity' => 2, 'unit_price' => '0.01', 'line_discount' => '1.55']],
        ];
        $this->patch(route('sales.update', $sale), $payload)->assertRedirectToRoute('sales.show', $sale);
        $this->assertSame('18.45', $sale->refresh()->total());
        $this->assertDatabaseCount('sale_items', 1);
        $this->assertDatabaseCount('payments', 0);

        $payload['status'] = Sale::COMPLETED;
        $this->patch(route('sales.update', $sale), $payload)->assertRedirectToRoute('sales.show', $sale);
        $sale->refresh();
        $this->assertNotNull($sale->completed_at);
        $this->assertSame('18.45', $sale->payments->sole()->amount);
        $this->assertSame(3, $fan->stockOnHand());
        $this->get(route('sales.show', $sale))->assertOk()->assertSeeText('₱18.45')->assertDontSeeText('Delete sale');
        $this->get(route('sales.edit', $sale))->assertForbidden();
        $this->patch(route('sales.update', $sale), $payload)->assertForbidden();
        $this->patch(route('sales.cancel', $sale))->assertForbidden();
        $this->delete(route('sales.destroy', $sale))->assertForbidden();
        $this->assertDatabaseCount('payments', 1);
        $this->assertNotSoftDeleted($sale);
    }

    public function test_only_admin_can_remove_saved_rows_from_a_draft(): void
    {
        $sale = Sale::factory()->create();
        $product = $this->stockedProduct();
        SaleItem::factory()->for($sale)->for($product)->create(['unit_price' => '9.00', 'line_discount' => 0]);
        SaleItem::factory()->for($sale)->create();
        $payload = [
            'fulfillment' => 'pickup', 'status' => 'draft',
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
        ];

        $this->actingAs($sale->user)->patch(route('sales.update', $sale), $payload)->assertForbidden();
        $this->assertSame(2, $sale->saleItems()->count());

        $admin = User::factory()->for(Role::factory()->state(['name' => Role::ADMIN]))->create();
        $this->actingAs($admin)->patch(route('sales.update', $sale), $payload)->assertRedirectToRoute('sales.show', $sale);
        $this->assertSame($product->id, $sale->saleItems()->sole()->product_id);
        $this->assertSame('18.00', $sale->refresh()->total());
    }

    public function test_checkout_stops_when_the_displayed_total_is_stale(): void
    {
        $product = $this->stockedProduct();
        $this->actingAs(User::factory()->create())->post(route('sales.store'), [
            'fulfillment' => 'pickup', 'status' => 'completed', 'payment_method' => 'cash', 'quoted_total' => '9.00',
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ])->assertSessionHasErrors('items');

        $this->assertDatabaseCount('sales', 0);
        $this->assertSame(5, $product->stockOnHand());
    }

    public function test_checkout_creates_a_delivery_customer_and_uses_server_prices_and_the_logged_in_cashier(): void
    {
        $this->travelTo(now('UTC')->setDate(2026, 12, 26)->setTime(17, 30));
        $staff = User::factory()->create();
        $a = $this->stockedProduct();
        $b = $this->stockedProduct();
        $response = $this->actingAs($staff)->post(route('sales.store'), [
            'customer_id' => 'new', 'customer_name' => 'Alex Cruz', 'fulfillment' => 'delivery',
            'delivery_address' => '123 Main St', 'status' => 'completed', 'payment_method' => 'gcash',
            'reference_no' => 'REF-42', 'amount' => '0.01', 'user_id' => 999, 'quoted_total' => '46.80',
            'items' => [
                ['product_id' => $a->id, 'quantity' => 2, 'line_discount' => '3.20', 'unit_price' => '0.01'],
                ['product_id' => $b->id, 'quantity' => 3, 'line_discount' => null],
            ],
        ]);

        $response->assertSessionHasNoErrors();
        $sale = Sale::query()->sole();
        $response->assertRedirectToRoute('sales.show', $sale);
        $this->assertSame('Alex Cruz', $sale->customer->name);
        $this->assertStringStartsWith('S-261227-', $sale->sale_number);
        $this->get(route('sales.show', $sale))->assertOk()->assertSeeText('Dec 27, 2026');
        $this->assertSame('123 Main St', $sale->delivery_address);
        $payment = $sale->payments->sole();
        $this->assertSame('46.80', $payment->amount);
        $this->assertSame('REF-42', $payment->reference_no);
        $this->assertSame('gcash', $payment->method);
        $this->assertTrue($payment->user->is($staff));
        $this->assertSame(3, $a->stockOnHand());
        $this->assertSame(2, $b->stockOnHand());
        $this->get(route('dashboard'))->assertViewHas('netSales', '46.80');
        $this->get(route('sales.index', ['q' => 'Alex', 'status' => 'completed']))->assertSeeText($sale->sale_number);
    }

    public function test_cancelled_draft_retains_the_customer_and_never_moves_stock_or_takes_payment(): void
    {
        $customer = Customer::factory()->create();
        $product = $this->stockedProduct();
        $this->actingAs(User::factory()->create())->post(route('sales.store'), [
            'customer_id' => $customer->id, 'fulfillment' => 'pickup', 'status' => 'draft',
            'items' => [['product_id' => $product->id, 'quantity' => 9]],
        ])->assertSessionHasNoErrors();
        $draft = Sale::query()->sole();
        $this->assertTrue($draft->customer->is($customer));
        $this->patch(route('sales.cancel', $draft))->assertRedirectToRoute('sales.show', $draft);
        $this->assertSame(Sale::CANCELLED, $draft->refresh()->status);
        $this->get(route('sales.edit', $draft))->assertForbidden();
        $this->post(route('sales.returns.store', $draft), [
            'sale_item_id' => $draft->saleItems->sole()->id, 'quantity' => 1, 'restock_qty' => 1,
            'reason' => 'Invalid return', 'refund_method' => 'cash',
        ])->assertForbidden();
        $this->assertDatabaseCount('payments', 0);
        $this->assertSame(5, $product->stockOnHand());
    }

    public function test_invalid_sale_requires_distinct_products_valid_quantities_customer_address_and_payment(): void
    {
        $product = $this->stockedProduct();
        $this->actingAs(User::factory()->create())->post(route('sales.store'), [
            'customer_id' => 999, 'fulfillment' => 'delivery', 'status' => 'completed',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 0],
                ['product_id' => (string) $product->id, 'quantity' => '1.5', 'line_discount' => '-2.00'],
            ],
        ])->assertSessionHasErrors([
            'items.0.product_id', 'items.0.quantity', 'items.1.quantity', 'items.1.line_discount',
            'customer_id', 'delivery_address', 'payment_method',
        ]);
        $this->assertDatabaseCount('sales', 0);
    }

    #[TestWith(['stock', 'items.1.quantity'])]
    #[TestWith(['discount', 'items.1.line_discount'])]
    #[TestWith(['inactive', 'items.1.product_id'])]
    #[TestWith(['archived', 'items.1.product_id'])]
    public function test_invalid_second_line_leaves_no_partial_sale_or_payment(string $problem, string $field): void
    {
        $first = $this->stockedProduct();
        $second = $this->stockedProduct();
        if ($problem === 'inactive') {
            $second->update(['is_active' => false]);
        }
        if ($problem === 'archived') {
            $second->delete();
        }

        $this->actingAs(User::factory()->create())->post(route('sales.store'), [
            'customer_id' => 'new', 'customer_name' => 'New Customer', 'status' => 'completed',
            'fulfillment' => 'pickup', 'payment_method' => 'card',
            'items' => [
                ['product_id' => $first->id, 'quantity' => 1],
                ['product_id' => $second->id, 'quantity' => $problem === 'stock' ? 6 : 1,
                    'line_discount' => $problem === 'discount' ? '10.01' : '0.00'],
            ],
        ])->assertSessionHasErrors([$field]);

        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('customers', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('sale_items', 0);
        $this->assertSame(5, $first->stockOnHand());
    }

    public function test_returns_allocate_the_discount_to_the_cent_and_only_restock_selected_units(): void
    {
        $product = $this->stockedProduct();
        $staff = User::factory()->create();
        $this->actingAs($staff)->post(route('sales.store'), [
            'fulfillment' => 'pickup', 'status' => 'completed', 'payment_method' => 'card',
            'items' => [['product_id' => $product->id, 'quantity' => 3, 'line_discount' => '1.00']],
        ])->assertSessionHasNoErrors();
        $sale = Sale::query()->sole();
        $line = $sale->saleItems->sole();
        $this->assertSame(2, $product->stockOnHand());
        $payload = [
            'sale_item_id' => $line->id, 'quantity' => 1, 'restock_qty' => 0,
            'refund_method' => 'card', 'refund_ref' => 'RET-1', 'reason' => 'Damaged',
            'refund_amount' => '9999.00', 'user_id' => 999,
        ];

        $this->post(route('sales.returns.store', $sale), $payload)->assertRedirectToRoute('sales.show', $sale);
        $return = SaleReturn::query()->sole();
        $this->assertTrue($return->user->is($staff));
        $this->assertSame('9.67', $return->refund_amount);
        $this->assertSame('RET-1', $return->refund_ref);
        $this->assertSame(2, $product->stockOnHand());
        $this->get(route('dashboard'))->assertViewHas('netSales', '19.33');
        $payload['quantity'] = 2;
        $payload['restock_qty'] = 2;
        $this->post(route('sales.returns.store', $sale), $payload)->assertSessionHasNoErrors();
        $this->assertSame('0.00', $sale->refresh()->netTotal());
        $this->assertSame(4, $product->stockOnHand());
        $this->get(route('sales.show', $sale))->assertSeeText('All items have been returned.');
        $this->post(route('sales.returns.store', $sale), $payload)->assertSessionHasErrors('quantity');
        $this->assertDatabaseCount('sale_returns', 2);
    }

    public function test_returns_cannot_restock_extra_units_or_reference_another_sale(): void
    {
        $item = SaleItem::factory()->for(Sale::factory()->completed())->create(['quantity' => 1]);
        $other = Sale::factory()->completed()->create();
        $payload = [
            'sale_item_id' => $item->id, 'quantity' => 1, 'restock_qty' => 2,
            'refund_method' => 'cash', 'reason' => 'Defective',
        ];
        $this->actingAs(User::factory()->create())
            ->post(route('sales.returns.store', $item->sale), $payload)->assertSessionHasErrors('restock_qty');
        $payload['restock_qty'] = 1;
        $this->post(route('sales.returns.store', $other), $payload)->assertNotFound();
        $this->assertDatabaseCount('sale_returns', 0);
    }

    public function test_admin_can_archive_a_sale_while_retaining_payments_and_reversing_its_stock_effect(): void
    {
        $admin = User::factory()->for(Role::factory()->state(['name' => Role::ADMIN]))->create();
        $product = $this->stockedProduct();
        $this->actingAs($admin)->post(route('sales.store'), [
            'fulfillment' => 'pickup', 'status' => 'completed', 'payment_method' => 'cash',
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
        ])->assertSessionHasNoErrors();
        $sale = Sale::query()->sole();

        $this->get(route('sales.show', $sale))->assertSeeText('Delete sale');
        $this->delete(route('sales.destroy', $sale))->assertRedirectToRoute('sales.index')->assertSessionHas('success');
        $this->assertSoftDeleted($sale);
        $this->assertSame(5, $product->stockOnHand());
        $this->assertSame('20.00', Payment::query()->sole()->amount);
        $this->get(route('sales.show', $sale))->assertNotFound();
    }
}
