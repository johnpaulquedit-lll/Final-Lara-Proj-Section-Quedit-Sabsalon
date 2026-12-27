<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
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

        $response = $this->actingAs($staff)->get(route('dashboard'))
            ->assertOk()->assertSeeText('No active products yet.')
            ->assertSeeText('No sales recorded yet.')->assertViewHas('netSales', '0.00')
            ->assertDontSee(route('users.index'));

        $days = collect($response->viewData('dailySales'));
        $this->assertCount(90, $days);
        $this->assertSame(0, $days->sum('completed'));
        $this->assertSame(0, $days->sum('salesCents'));
        $this->assertSame(0, $days->sum('refundCents'));
    }

    #[TestWith(['admin@example.test'])]
    #[TestWith(['staff@example.test'])]
    public function test_both_roles_see_posted_stock_and_completed_sales_after_refunds(string $email): void
    {
        $this->travelTo(now('UTC')->setDate(2027, 4, 1)->setTime(16, 1));
        $this->seed();
        $user = User::query()->where('email', $email)->sole();

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertOk()->assertSeeText('Extension Cord')->assertSeeText('DEMO-011')
            ->assertSeeText('Daily net sales')->assertSeeText('Daily breakdown')
            ->assertSeeText('₱7,575.50')->assertViewHas('completed', 10)->assertViewHas('lowCount', 1);
        $days = collect($response->viewData('dailySales'))->keyBy('date');
        $this->assertSame(10, $days->sum('completed'));
        $this->assertSame(389700, $days['2027-03-23']['salesCents']);
        $this->assertSame(31900, $days['2027-03-24']['salesCents']);
        $this->assertSame(129900, $days['2027-03-24']['refundCents']);
        $this->assertSame(757550, $days->sum('salesCents') - $days->sum('refundCents'));
        $this->assertSame(10, $days->take(-30)->sum('completed'));
        $this->assertSame(6, $days->take(-7)->sum('completed'));
        $this->assertSame(0, $days['2027-04-02']['completed']);
        $rows = $response->viewData('products');
        $this->assertCount(10, $rows);
        $this->assertSame(9, $rows->firstWhere('product.sku', 'FAN-01')['stock']);
        $this->assertSame(2, $rows->firstWhere('product.sku', 'CORD-01')['stock']);
    }

    public function test_chart_groups_by_manila_completion_date_and_keeps_recent_refunds_on_older_sales(): void
    {
        $this->travelTo(now('UTC')->setDate(2026, 12, 31)->setTime(16, 15));
        $oldDate = now()->subDays(90);
        $old = Sale::factory()->completed()->create(['sale_date' => $oldDate, 'completed_at' => $oldDate]);
        $item = SaleItem::factory()->for($old)->create(['quantity' => 1, 'unit_price' => '29.95']);
        SaleReturn::factory()->for($item)->create(['refund_amount' => '29.95']);

        foreach (['10.01', '20.02'] as $price) {
            $sale = Sale::factory()->completed()->create([
                'sale_date' => now()->subDays(2),
                'completed_at' => now()->subMinutes(16),
            ]);
            SaleItem::factory()->for($sale)->create(['quantity' => 1, 'unit_price' => $price]);
        }

        $response = $this->actingAs($old->user)->get(route('dashboard'));

        $response->assertOk()->assertViewHas('completed', 3)->assertViewHas('netSales', '30.03');
        $days = collect($response->viewData('dailySales'));
        $this->assertCount(90, $days);
        $this->assertSame('2026-10-04', $days->first()['date']);
        $this->assertSame(2, $days->sum('completed'));
        $this->assertSame(3003, $days->sum('salesCents'));
        $this->assertSame(3003, $days->firstWhere('date', '2026-12-31')['salesCents']);
        $this->assertSame(['date' => '2027-01-01', 'completed' => 0, 'salesCents' => 0, 'refundCents' => 2995], $days->last());
    }

    public function test_chart_uses_the_sale_date_when_completion_time_is_missing_and_excludes_cancelled_sales(): void
    {
        $this->travelTo(now('UTC')->setDate(2026, 12, 27)->startOfDay());
        $sale = Sale::factory()->create(['status' => Sale::COMPLETED, 'sale_date' => now()->subDays(89)]);
        SaleItem::factory()->for($sale)->create(['quantity' => 2, 'unit_price' => '39.95', 'line_discount' => '0.05']);
        $cancelled = Sale::factory()->create(['status' => Sale::CANCELLED]);
        SaleItem::factory()->for($cancelled)->create();

        $response = $this->actingAs($sale->user)->get(route('dashboard'));

        $response->assertOk()->assertViewHas('completed', 1)->assertViewHas('netSales', '79.85');
        $days = collect($response->viewData('dailySales'));
        $this->assertSame(7985, $days->first()['salesCents']);
        $this->assertSame(0, $days->last()['completed']);
        $this->assertSame(7985, $days->sum('salesCents'));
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

    public function test_inventory_filters_use_available_stock_and_keep_the_dashboard_low_stock_link(): void
    {
        $this->seed();
        $this->actingAs(User::query()->where('email', 'staff@example.test')->sole());
        Product::factory()->create(['name' => 'Floor Fan', 'sku' => 'FAN-03', 'reorder_level' => 0]);
        Product::factory()->create(['name' => 'Inactive Fan', 'is_active' => false]);

        $this->get(route('dashboard.inventory', ['q' => 'fan', 'status' => 'out-of-stock']))
            ->assertOk()->assertSeeText('1 product found')->assertSeeText('Floor Fan')
            ->assertDontSeeText('Stand Fan')->assertDontSeeText('Inactive Fan');
        $this->get(route('dashboard.inventory', ['q' => 'fan', 'status' => 'in-stock']))
            ->assertOk()->assertSeeText('2 products found')->assertSeeText('Stand Fan')
            ->assertSeeText('Desk Fan')->assertDontSeeText('Floor Fan');
        foreach ([['status' => 'low'], ['low' => 1]] as $filters) {
            $this->get(route('dashboard.inventory', $filters))
                ->assertOk()->assertSeeText('2 products found')->assertSeeText('Extension Cord')
                ->assertSeeText('Floor Fan')->assertDontSeeText('Stand Fan');
        }
        $this->get(route('dashboard.inventory', ['q' => 'CORD-01', 'status' => 'in-stock']))
            ->assertOk()->assertSeeText('0 products found')->assertSeeText('No products match these filters.');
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
        $this->travelTo(now('UTC')->setDate(2026, 12, 27)->startOfDay());
        $this->seed();
        $sale = Sale::query()->where('sale_number', 'DEMO-001')->sole();
        $sale->delete();

        $response = $this->actingAs($sale->user)->get(route('dashboard'));

        $response->assertOk()->assertViewHas('completed', 9)->assertSeeText('₱4,977.50');
        $days = collect($response->viewData('dailySales'));
        $this->assertSame(497750, $days->sum('salesCents'));
        $this->assertSame(0, $days->sum('refundCents'));
        $this->assertSame(11, $response->viewData('products')->firstWhere('product.sku', 'FAN-01')['stock']);
    }
}
