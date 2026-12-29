<?php

namespace Tests\Feature;

use App\Models\GoodsReceipt;
use App\Models\Product;
use App\Models\ReceiptItem;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\StockAdjustment;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class InventoryManagementTest extends TestCase
{
    use RefreshDatabase;

    #[TestWith(['GET', 'suppliers.index'])]
    #[TestWith(['POST', 'suppliers.store'])]
    #[TestWith(['GET', 'receipts.index'])]
    #[TestWith(['POST', 'receipts.store'])]
    #[TestWith(['PATCH', 'receipts.post'])]
    #[TestWith(['PATCH', 'receipts.update'])]
    #[TestWith(['POST', 'adjustments.store'])]
    #[TestWith(['GET', 'inventory.history'])]
    public function test_inventory_tools_require_login(string $method, string $route): void
    {
        $url = route($route, $method === 'PATCH' ? [1] : []);

        $this->call($method, $url)->assertRedirectToRoute('login');
    }

    public function test_staff_can_manage_supplier_contacts_but_cannot_delete_them(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get(route('suppliers.create'))->assertOk();
        $this->post(route('suppliers.store'), ['name' => '', 'email' => 'invalid'])
            ->assertSessionHasErrors(['name', 'email']);
        $this->post(route('suppliers.store'), ['name' => 'Appliances <Wholesale>', 'phone' => '09123456'])
            ->assertRedirectToRoute('suppliers.index');
        $supplier = Supplier::query()->sole();

        $this->get(route('suppliers.edit', $supplier))->assertOk()->assertDontSeeText('Delete supplier');
        $this->patch(route('suppliers.update', $supplier), ['name' => $supplier->name, 'contact_person' => 'Chris'])
            ->assertRedirectToRoute('suppliers.index');
        $this->assertSame('Chris', $supplier->fresh()->contact_person);
        $this->get(route('suppliers.index', ['q' => 'Chris']))->assertOk()
            ->assertSeeText('Appliances <Wholesale>')->assertDontSee('<Wholesale>', false);

        $this->delete(route('suppliers.destroy', $supplier))->assertForbidden();
        $this->assertModelExists($supplier);
    }

    public function test_admin_can_only_delete_suppliers_without_receipts(): void
    {
        $this->actingAs(User::factory()->for(Role::factory()->create(['name' => Role::ADMIN]))->create());
        $used = GoodsReceipt::factory()->create()->supplier;
        $unused = Supplier::factory()->create();

        $this->get(route('suppliers.edit', $unused))->assertOk()->assertSeeText('Delete supplier');
        $this->delete(route('suppliers.destroy', $used))->assertSessionHasErrors('supplier');
        $this->assertModelExists($used);
        $this->delete(route('suppliers.destroy', $unused))->assertRedirectToRoute('suppliers.index');
        $this->assertModelMissing($unused);
    }

    public function test_receiving_needs_a_supplier_and_an_active_product(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get(route('receipts.create'))->assertOk()->assertSeeText('Add supplier');
        Supplier::factory()->create();
        Product::factory()->create(['is_active' => false]);

        $this->get(route('receipts.create'))->assertOk()->assertSeeText('No active products');
        $this->get(route('adjustments.create'))->assertOk()->assertSeeText('No active products');
        $this->get(route('inventory.history'))->assertOk()->assertSeeText('No stock movements yet.');
    }

    public function test_a_multiline_draft_only_changes_inventory_when_posted_once(): void
    {
        $this->freezeTime();
        $this->actingAs($staff = User::factory()->create());
        $supplier = Supplier::factory()->create(['name' => 'Bay Supply']);
        [$fan, $lamp] = Product::factory()->count(2)->create();
        $this->get(route('receipts.create'))->assertOk()->assertSeeText('Bay Supply')->assertSeeText($fan->sku);

        $response = $this->post(route('receipts.store'), [
            'supplier_id' => $supplier->id, 'supplier_ref' => 'INV-17', 'status' => 'draft',
            'user_id' => 9000, 'posted_at' => now()->subDay(),
            'items' => [
                ['product_id' => $fan->id, 'quantity' => 12, 'unit_cost' => '100.25'],
                ['product_id' => $lamp->id, 'quantity' => 2, 'unit_cost' => '14.10'],
            ],
        ]);

        $receipt = GoodsReceipt::query()->sole();
        $response->assertRedirectToRoute('receipts.show', $receipt);
        $this->assertSame($staff->id, $receipt->user_id);
        $this->assertNull($receipt->posted_at);
        $this->assertSame(0, $fan->stockOnHand());
        $this->assertSame('1231.20', $receipt->totalCost());
        $this->get(route('receipts.index', ['q' => 'Bay', 'status' => 'draft']))->assertOk()->assertSeeText('INV-17');
        $this->get(route('receipts.show', $receipt))->assertOk()->assertSeeText('Post receipt')->assertSeeText('₱1,231.20');
        $this->travel(1)->hour();
        $this->patch(route('receipts.post', $receipt))->assertRedirectToRoute('receipts.show', $receipt);
        $this->assertTrue($receipt->fresh()->posted_at->isSameSecond(now()));
        $this->assertSame(12, $fan->stockOnHand());
        $this->assertSame(2, $lamp->stockOnHand());
        $this->get(route('receipts.show', $receipt))->assertOk()->assertDontSeeText('Post receipt');
        $this->patch(route('receipts.post', $receipt))->assertSessionHasErrors('receipt');
        $this->assertSame(12, $fan->stockOnHand());
    }

    public function test_staff_can_correct_a_draft_and_cannot_edit_it_after_posting(): void
    {
        $this->actingAs(User::factory()->create());
        $item = ReceiptItem::factory()->create(['quantity' => 3]);
        $draft = $item->goodsReceipt;
        $data = [
            'supplier_id' => $draft->supplier_id, 'supplier_ref' => $draft->supplier_ref,
            'status' => 'draft', 'items' => [['product_id' => $item->product_id, 'quantity' => 5, 'unit_cost' => '10.00']],
        ];

        $this->get(route('receipts.edit', $draft))->assertOk()->assertSee($draft->supplier_ref);
        $this->patch(route('receipts.update', $draft), $data)->assertRedirectToRoute('receipts.show', $draft);
        $this->assertSame(5, $item->fresh()->quantity);
        $this->assertSame(0, $item->product->stockOnHand());
        $this->assertDatabaseCount('goods_receipts', 1);
        $this->patch(route('receipts.update', $draft), ['status' => 'posted'] + $data)->assertSessionHasNoErrors();
        $this->get(route('receipts.edit', $draft))->assertForbidden();
        $this->patch(route('receipts.update', $draft), $data)->assertForbidden();
        $this->assertSame(5, $item->product->stockOnHand());
    }

    public function test_only_an_admin_can_remove_an_existing_receipt_line(): void
    {
        $draft = GoodsReceipt::factory()->create();
        [$first, $second] = ReceiptItem::factory()->count(2)->for($draft)->create();
        $data = [
            'supplier_id' => $draft->supplier_id, 'supplier_ref' => $draft->supplier_ref, 'status' => 'draft',
            'items' => [['product_id' => $first->product_id, 'quantity' => 5, 'unit_cost' => '10.00']],
        ];

        $this->actingAs(User::factory()->create())->patch(route('receipts.update', $draft), $data)->assertForbidden();
        $this->assertModelExists($second);
        $admin = User::factory()->for(Role::factory()->create(['name' => Role::ADMIN]))->create();
        $this->actingAs($admin)->patch(route('receipts.update', $draft), $data)->assertRedirectToRoute('receipts.show', $draft);
        $this->assertModelMissing($second);
        $this->assertSame(5, $first->fresh()->quantity);
    }

    public function test_direct_receiving_prevents_duplicate_references_per_supplier(): void
    {
        $this->actingAs(User::factory()->create());
        $product = Product::factory()->create();
        $data = [
            'supplier_id' => Supplier::factory()->create()->id, 'supplier_ref' => 'NB-1', 'status' => 'posted',
            'items' => [['product_id' => $product->id, 'quantity' => 12, 'unit_cost' => '100']],
        ];

        $this->post(route('receipts.store'), $data)->assertSessionHasNoErrors();
        $this->assertSame(12, $product->stockOnHand());
        $this->post(route('receipts.store'), $data)->assertSessionHasErrors('supplier_ref');
        $this->assertDatabaseCount('receipt_items', 1);
        $data['supplier_id'] = Supplier::factory()->create()->id;
        $this->post(route('receipts.store'), $data)->assertSessionHasNoErrors();
        $this->assertSame(24, $product->stockOnHand());
    }

    public function test_bad_receipt_lines_leave_no_partial_stock(): void
    {
        $this->actingAs(User::factory()->create());
        $product = Product::factory()->create();
        $line = ['product_id' => $product->id, 'quantity' => 2, 'unit_cost' => '100.00'];
        $data = ['supplier_id' => Supplier::factory()->create()->id, 'supplier_ref' => 'R1', 'status' => 'posted'];

        $this->post(route('receipts.store'), $data + ['items' => [$line, [
            'product_id' => $product->id, 'quantity' => 0, 'unit_cost' => '1.222',
        ]]])->assertSessionHasErrors(['items.1.product_id', 'items.1.quantity', 'items.1.unit_cost']);
        $this->post(route('receipts.store'), $data + ['items' => [$line, ['product_id' => 9999] + $line]])
            ->assertSessionHasErrors('items');
        $this->post(route('receipts.store'), ['supplier_id' => 9999, 'items' => [$line]] + $data)
            ->assertSessionHasErrors('supplier_id');
        $this->assertDatabaseCount('goods_receipts', 0);
        $this->assertDatabaseCount('receipt_items', 0);
    }

    public function test_draft_with_an_archived_product_cannot_be_posted(): void
    {
        $this->actingAs(User::factory()->create());
        $line = ReceiptItem::factory()->create();
        $line->product->delete();

        $this->patch(route('receipts.post', $line->goodsReceipt))->assertSessionHasErrors('items');
        $this->assertNull($line->goodsReceipt->fresh()->posted_at);
    }

    public function test_staff_can_record_signed_corrections_with_a_required_reason_and_no_negative_stock(): void
    {
        $this->actingAs($staff = User::factory()->create());
        $product = Product::factory()->create(['reorder_level' => 2]);
        $this->get(route('adjustments.create', ['product' => $product->id]))->assertOk()->assertSeeText($product->sku);
        $data = ['product_id' => $product->id, 'quantity' => 3, 'reason' => 'Count correction', 'user_id' => 9000, 'qty_change' => -99];

        $this->post(route('adjustments.store'), ['direction' => 'add'] + $data)
            ->assertRedirectToRoute('inventory.history', ['product' => $product->id]);
        $this->assertSame($staff->id, StockAdjustment::query()->sole()->user_id);
        $this->assertSame(3, $product->stockOnHand());
        $this->post(route('adjustments.store'), ['direction' => 'remove', 'quantity' => 1, 'reason' => 'Damaged fan'] + $data)
            ->assertSessionHasNoErrors();
        $this->assertSame(2, $product->stockOnHand());
        $this->assertTrue($product->isLowStock());

        $this->post(route('adjustments.store'), ['direction' => 'remove'] + $data)->assertSessionHasErrors('quantity');
        $this->post(route('adjustments.store'), ['direction' => 'invalid', 'quantity' => -1, 'reason' => ''] + $data)
            ->assertSessionHasErrors(['direction', 'quantity', 'reason']);
        $product->update(['is_active' => false]);
        $this->post(route('adjustments.store'), ['direction' => 'add'] + $data)->assertSessionHasErrors('product_id');
        $this->assertDatabaseCount('stock_adjustments', 2);
    }

    public function test_history_reconciles_the_four_erd_movements_and_excludes_drafts_and_unrestocked_returns(): void
    {
        $this->freezeTime();
        $this->actingAs(User::factory()->create());
        $product = Product::factory()->create(['sku' => 'FAN-01']);
        $receipt = GoodsReceipt::factory()->posted()->create(['supplier_ref' => 'FAN-DELIVERY']);
        ReceiptItem::factory()->for($product)->for($receipt)->create(['quantity' => 12]);
        ReceiptItem::factory()->for($product)->create(['quantity' => 20]);
        $sale = Sale::factory()->completed()->create();
        $line = SaleItem::factory()->for($product)->for($sale)->create(['quantity' => 3]);
        SaleItem::factory()->for($product)->create(['quantity' => 7]);
        SaleReturn::factory()->for($line)->create(['restock_qty' => 1]);
        SaleReturn::factory()->for($line)->create(['restock_qty' => 0]);
        StockAdjustment::factory()->for($product)->create(['qty_change' => -1, 'reason' => 'Damage <broken>']);
        StockAdjustment::factory()->create(['reason' => 'Other item']);

        $response = $this->get(route('inventory.history', ['product' => $product->id]));
        $response->assertOk()->assertSeeTextInOrder(['Adjustment', 'Damage <broken>', 'Restock', 'Sale', 'Delivery', 'FAN-DELIVERY'])
            ->assertDontSee('<broken>', false)->assertDontSeeText('Other item')->assertSee(route('receipts.show', $receipt))
            ->assertSee(route('sales.show', $sale));
        $this->assertSame([9, 10, 9, 12], $response->viewData('movements')->pluck('balance')->all());
        $this->assertSame(9, $product->stockOnHand());

        $sale->delete();
        $product->delete();
        $history = $this->get(route('inventory.history', ['product' => $product->id]))->assertOk()->assertSeeText('(archived)');
        $this->assertSame([11, 12], $history->viewData('movements')->pluck('balance')->all());
    }

    public function test_stock_history_uses_the_posting_date_and_keeps_backdated_damage_before_a_sale(): void
    {
        $this->freezeTime();
        $this->actingAs(User::factory()->create());
        $product = Product::factory()->create();
        $receipt = GoodsReceipt::factory()->posted()->create([
            'received_at' => now()->subDays(8), 'posted_at' => now()->subDays(4),
        ]);
        ReceiptItem::factory()->for($product)->for($receipt)->create(['quantity' => 12]);
        $sale = Sale::factory()->completed()->create(['completed_at' => now()->subDay()]);
        $line = SaleItem::factory()->for($product)->for($sale)->create(['quantity' => 3]);
        SaleReturn::factory()->for($line)->create(['restock_qty' => 1]);
        StockAdjustment::factory()->for($product)->create(['adjusted_at' => now()->subDays(2), 'qty_change' => -1]);

        $entries = $this->get(route('inventory.history', ['product' => $product->id]))->assertOk()->viewData('movements');

        $this->assertSame(['Restock', 'Sale', 'Adjustment', 'Delivery'], $entries->pluck('kind')->all());
        $this->assertSame([9, 8, 11, 12], $entries->pluck('balance')->all());
        $this->assertTrue($entries->last()->occurred_at->equalTo($receipt->posted_at));
    }

    public function test_running_balances_include_earlier_pages_and_stay_separate_per_product(): void
    {
        $this->freezeTime();
        $this->actingAs(User::factory()->create());
        $product = Product::factory()->create();
        StockAdjustment::factory()->for($product)->count(21)->create(['qty_change' => 1]);
        StockAdjustment::factory()->create(['qty_change' => 8]);

        $first = $this->get(route('inventory.history'))->assertOk()->viewData('movements');
        $this->assertSame(8, $first->first()->balance);
        $this->assertSame(21, $first->get(1)->balance);
        $older = $this->get(route('inventory.history', ['page' => 2, 'product' => $product->id]));
        $this->assertSame(1, $older->assertOk()->viewData('movements')->first()->balance);
    }
}
