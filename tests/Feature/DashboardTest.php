<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    #[TestWith(['dashboard.inventory'])]
    #[TestWith(['dashboard.sales'])]
    public function test_guests_must_sign_in_to_view_store_records(string $route): void
    {
        $this->get(route($route))->assertRedirectToRoute('login');
    }

    #[TestWith(['admin@example.test', true])]
    #[TestWith(['staff@example.test', false])]
    public function test_sidebar_provides_role_appropriate_navigation_and_sign_out(string $email, bool $canManageUsers): void
    {
        $this->seed();
        $user = User::query()->where('email', $email)->sole();

        $response = $this->actingAs($user)->get(route('dashboard.inventory'));

        $response->assertOk()->assertSee(route('dashboard'))->assertSee(route('dashboard.sales'))
            ->assertSee(route('profile.edit'))->assertSeeText('Sign out')
            ->assertSee('method="POST" action="'.route('logout').'"', false);
        if ($canManageUsers) {
            $response->assertSee(route('users.index'));
        } else {
            $response->assertDontSee(route('users.index'));
        }
    }

    public function test_an_empty_store_has_no_stock_or_sales_and_staff_cannot_see_the_users_link(): void
    {
        $staff = User::factory()->create();

        $this->actingAs($staff)->get(route('dashboard'))
            ->assertOk()->assertSeeText('No active products yet.')
            ->assertSeeText('No sales recorded yet.')->assertViewHas('netSales', '0.00')
            ->assertDontSee(route('users.index'));
    }

    #[TestWith(['admin@example.test'])]
    #[TestWith(['staff@example.test'])]
    public function test_both_roles_see_posted_stock_and_completed_sales_after_refunds(string $email): void
    {
        $this->seed();
        $user = User::query()->where('email', $email)->sole();

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertOk()->assertSeeText('Extension Cord')->assertSeeText('DEMO-011')
            ->assertSeeText('₱7,575.50')->assertViewHas('completed', 10)->assertViewHas('lowCount', 1);
        $rows = $response->viewData('products');
        $this->assertCount(10, $rows);
        $this->assertSame(9, $rows->firstWhere('product.sku', 'FAN-01')['stock']);
        $this->assertSame(2, $rows->firstWhere('product.sku', 'CORD-01')['stock']);
    }

    public function test_low_stock_includes_the_threshold_and_omits_archived_and_inactive_products(): void
    {
        $staff = User::factory()->create();
        Product::factory()->create(['name' => 'Threshold fan', 'reorder_level' => 0]);
        Product::factory()->create(['name' => 'Inactive fan', 'is_active' => false]);
        Product::factory()->create(['name' => 'Archived fan'])->delete();

        $this->actingAs($staff)->get(route('dashboard.inventory', ['low' => 1, 'q' => 'fan']))
            ->assertOk()->assertSeeText('Threshold fan')->assertDontSeeText('Inactive fan')
            ->assertDontSeeText('Archived fan')->assertSeeText('Out of stock');
    }

    public function test_inventory_can_be_searched_by_sku_and_filtered_for_low_stock(): void
    {
        $this->seed();
        $this->actingAs(User::query()->where('email', 'staff@example.test')->sole());

        $this->get(route('dashboard.inventory', ['q' => 'FAN-01']))
            ->assertOk()->assertSeeText('Stand Fan')->assertSeeText('9 PC')->assertDontSeeText('Desk Fan');
        $this->get(route('dashboard.inventory', ['low' => 1]))
            ->assertOk()->assertSeeText('Extension Cord')->assertDontSeeText('Stand Fan');
    }

    public function test_staff_can_find_a_sale_and_see_payments_returns_and_discounts(): void
    {
        $this->seed();
        $this->actingAs(User::query()->where('email', 'staff@example.test')->sole());

        $this->get(route('dashboard.sales', ['q' => 'DEMO-001']))
            ->assertOk()->assertSeeText('Ana Reyes')->assertSeeText('Stand Fan')
            ->assertSeeText('Refunded ₱1,299.00')->assertSeeText('Paid ₱3,897.00')
            ->assertDontSeeText('DEMO-002');
        $this->get(route('dashboard.sales', ['q' => 'walk-in', 'status' => 'completed']))
            ->assertOk()->assertSeeText('Walk-in')->assertSeeText('₱9.00 discount');
        $this->get(route('dashboard.sales', ['q' => 'Diego', 'status' => 'draft']))
            ->assertOk()->assertSeeText('DEMO-011')->assertSeeText('No payments recorded.');
    }

    public function test_archived_sales_do_not_affect_net_sales_or_stock(): void
    {
        $this->seed();
        $sale = Sale::query()->where('sale_number', 'DEMO-001')->sole();
        $sale->delete();

        $response = $this->actingAs($sale->user)->get(route('dashboard'));

        $response->assertOk()->assertViewHas('completed', 9)->assertSeeText('₱4,977.50');
        $this->assertSame(11, $response->viewData('products')->firstWhere('product.sku', 'FAN-01')['stock']);
    }
}
