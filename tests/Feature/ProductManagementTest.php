<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ProductManagementTest extends TestCase
{
    use RefreshDatabase;

    #[TestWith(['GET', 'products.index'])]
    #[TestWith(['GET', 'products.create'])]
    #[TestWith(['POST', 'products.store'])]
    #[TestWith(['GET', 'products.show'])]
    #[TestWith(['GET', 'products.edit'])]
    #[TestWith(['PATCH', 'products.update'])]
    #[TestWith(['DELETE', 'products.destroy'])]
    public function test_guests_must_sign_in_to_manage_products(string $method, string $route): void
    {
        $product = Product::factory()->create();
        $url = route($route, in_array($route, ['products.index', 'products.create', 'products.store'], true) ? [] : [$product]);

        $this->call($method, $url)->assertRedirectToRoute('login');
    }

    public function test_staff_can_create_a_product_with_catalog_relationships_but_cannot_set_stock_or_delete_it(): void
    {
        $this->actingAs(User::factory()->create());
        $category = Category::factory()->create(['name' => 'Kitchen']);
        $brand = Brand::factory()->create(['name' => 'North Star']);
        $unit = Unit::factory()->create(['name' => 'Piece', 'code' => 'PC']);

        $this->get(route('products.create'))->assertOk()
            ->assertSeeText('Kitchen')->assertSeeText('North Star')->assertSeeText('Piece (PC)');

        $response = $this->post(route('products.store'), [
            'sku' => ' kettle-02 ', 'name' => 'Steel Kettle', 'model' => 'SK-3',
            'category_id' => $category->id, 'brand_id' => $brand->id, 'unit_id' => $unit->id,
            'selling_price' => '1299.5', 'reorder_level' => 4, 'is_active' => '1',
            'stock' => 50, 'deleted_at' => now()->toDateTimeString(),
        ]);

        $product = Product::query()->sole();
        $response->assertRedirectToRoute('products.show', $product)->assertSessionHas('success');
        $this->assertSame('KETTLE-02', $product->sku);
        $this->assertSame('1299.50', $product->selling_price);
        $this->assertSame(4, $product->reorder_level);
        $this->assertTrue($product->is_active);
        $this->assertSame(0, $product->stockOnHand());

        $this->get(route('products.show', $product))->assertOk()->assertSeeText('Steel Kettle')
            ->assertSeeText('SK-3')->assertSeeText('North Star')->assertSeeText('Kitchen')
            ->assertSeeText('₱1,299.50 per PC')->assertSeeText('Out of stock')
            ->assertSee(route('products.edit', $product))->assertDontSeeText('Delete product');

        $this->delete(route('products.destroy', $product))->assertForbidden();
        $this->assertNotSoftDeleted($product);
    }

    public function test_staff_can_keep_the_sku_clear_optional_fields_and_deactivate_a_product(): void
    {
        $this->actingAs(User::factory()->create());
        $product = Product::factory()->create(['sku' => 'FAN-01']);
        $category = Category::factory()->create();
        $unit = Unit::factory()->create();

        $this->get(route('products.edit', $product))->assertOk()->assertSee('FAN-01');
        $this->patch(route('products.update', $product), [
            'name' => 'New fan', 'sku' => 'FAN-01', 'model' => '', 'brand_id' => '',
            'category_id' => $category->id, 'unit_id' => $unit->id,
            'selling_price' => '250', 'reorder_level' => 0, 'is_active' => '0',
        ])->assertRedirectToRoute('products.show', $product)->assertSessionHas('success');

        $product->refresh();
        $this->assertSame('New fan', $product->name);
        $this->assertSame('250.00', $product->selling_price);
        $this->assertSame(0, $product->reorder_level);
        $this->assertTrue($product->unit->is($unit));
        $this->assertTrue($product->category->is($category));
        $this->assertNull($product->brand_id);
        $this->assertNull($product->model);
        $this->assertFalse($product->is_active);
        $this->get(route('dashboard.inventory'))->assertDontSeeText('New fan');
        $this->get(route('products.index', ['status' => 'inactive']))->assertOk()->assertSeeText('New fan');
    }

    public function test_invalid_form_shows_errors_and_preserves_input_without_creating_a_product(): void
    {
        $this->actingAs(User::factory()->create());
        $form = route('products.create');

        $this->from($form)->post(route('products.store'), [
            'name' => '', 'sku' => 'TEST-01', 'model' => str_repeat('a', 256),
            'brand_id' => 999, 'category_id' => 999, 'unit_id' => 999,
            'selling_price' => '3.456', 'reorder_level' => -1, 'is_active' => 2,
        ])->assertRedirect($form)->assertSessionHasErrors([
            'name', 'model', 'brand_id', 'category_id', 'unit_id', 'reorder_level', 'is_active',
            'selling_price' => 'Enter a price with up to two decimal places.',
        ])->assertSessionHasInput('sku', 'TEST-01');

        $this->assertDatabaseCount('products', 0);
    }

    #[TestWith(['-1', '0.5'])]
    #[TestWith(['10000000000.00', '4294967296'])]
    public function test_update_rejects_another_sku_and_out_of_range_values(string $price, string $reorderLevel): void
    {
        $this->actingAs(User::factory()->create());
        $product = Product::factory()->create(['sku' => 'TEST-01', 'selling_price' => '5.50', 'reorder_level' => 1]);
        Product::factory()->create(['sku' => 'TEST-02']);

        $this->patch(route('products.update', $product), [
            'name' => 'Test', 'category_id' => $product->category_id, 'unit_id' => $product->unit_id,
            'sku' => 'test-02', 'selling_price' => $price, 'reorder_level' => $reorderLevel, 'is_active' => 1,
        ])->assertSessionHasErrors(['sku', 'selling_price', 'reorder_level']);

        $this->assertSame('TEST-01', $product->refresh()->sku);
        $this->assertSame('5.50', $product->selling_price);
        $this->assertSame(1, $product->reorder_level);
    }

    public function test_product_search_is_paginated_and_preserves_the_search_and_status(): void
    {
        $this->actingAs(User::factory()->create());
        Product::factory()->count(10)->create(['name' => 'Desk Fan']);
        Product::factory()->create(['name' => 'Stand Fan']);
        Product::factory()->create(['name' => 'Box Fan', 'is_active' => false]);
        $filters = ['q' => 'fan', 'status' => 'active'];

        $this->get(route('products.index', $filters))->assertOk()->assertSeeText('11 products found')
            ->assertSeeText('Desk Fan')->assertDontSeeText('Box Fan')->assertDontSeeText('Stand Fan')
            ->assertSee(route('products.index', $filters + ['page' => 2]));

        $this->get(route('products.index', $filters + ['page' => 2]))->assertOk()
            ->assertSeeText('Stand Fan')->assertDontSeeText('Desk Fan');
    }

    #[TestWith(['FAN-01'])]
    #[TestWith(['SF-16'])]
    #[TestWith(['Cool Breeze'])]
    #[TestWith(['Appliances'])]
    public function test_catalog_can_find_a_product_by_sku_model_brand_or_category(string $query): void
    {
        $this->actingAs(User::factory()->create());
        Product::factory()->for(Brand::factory()->state(['name' => 'Cool Breeze']))
            ->for(Category::factory()->state(['name' => 'Appliances']))
            ->create(['name' => '<b>Stand Fan</b>', 'sku' => 'FAN-01', 'model' => 'SF-16']);
        Product::factory()->create(['name' => 'Wall hook', 'sku' => 'HOOK-01', 'model' => null, 'brand_id' => null]);

        $this->get(route('products.index', ['q' => $query]))->assertOk()
            ->assertSee('<b>Stand Fan</b>')->assertDontSee('<b>Stand Fan</b>', false)->assertDontSeeText('Wall hook');
    }

    public function test_admin_deletion_preserves_stock_and_sale_history_and_reserves_the_sku(): void
    {
        $this->seed();
        $this->actingAs(User::query()->where('email', 'admin@example.test')->sole());
        $fan = Product::query()->where('sku', 'FAN-01')->sole();
        $receipt = $fan->receiptItems()->sole();
        $saleItem = $fan->saleItems()->firstOrFail();

        $this->get(route('dashboard.inventory'))->assertOk()->assertSee(route('products.show', $fan));
        $this->get(route('products.show', $fan))->assertOk()->assertSeeText('9 PC')->assertSeeText('Delete product');
        $this->delete(route('products.destroy', $fan))->assertRedirectToRoute('products.index')->assertSessionHas('success');

        $this->assertSoftDeleted($fan);
        $this->assertTrue($receipt->fresh()->product->is($fan));
        $this->assertTrue($saleItem->fresh()->product->is($fan));
        $this->get(route('products.show', $fan))->assertNotFound();
        $this->get(route('products.index', ['q' => 'FAN-01']))->assertSeeText('No products match these filters.');
        $this->post(route('products.store'), $fan->only([
            'name', 'sku', 'unit_id', 'category_id', 'selling_price', 'reorder_level', 'is_active',
        ]))->assertSessionHasErrors(['sku']);
    }
}
