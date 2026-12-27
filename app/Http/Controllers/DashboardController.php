<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Sale;
use Brick\Math\BigDecimal;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $salesReady = $this->salesReady();
        $products = $this->products($salesReady);
        $sales = $salesReady ? Sale::query()->with(['customer', 'saleItems'])->latest('sale_date')->latest('id')->limit(6)->get() : collect();

        return view('dashboard', [
            'products' => $products,
            'lowCount' => $products->where('low', true)->count(),
            'sales' => $sales,
            'salesReady' => $salesReady,
            ...$this->salesSummary($salesReady),
        ]);
    }

    /**
     * @return array{completed: int, netSales: string, dailySales: list<array{date: string, completed: int, salesCents: int, refundCents: int}>}
     */
    private function salesSummary(bool $salesReady): array
    {
        if (! $salesReady) {
            return ['completed' => 0, 'netSales' => '0.00', 'dailySales' => []];
        }

        $today = now(Sale::STORE_TIMEZONE)->toImmutable();
        $days = [];
        for ($offset = 89; $offset >= 0; $offset--) {
            $date = $today->subDays($offset)->toDateString();
            $days[$date] = ['date' => $date, 'completed' => 0, 'salesCents' => 0, 'refundCents' => 0];
        }

        $completed = 0;
        $netSales = BigDecimal::of('0.00');
        $orders = Sale::query()->where('status', Sale::COMPLETED)
            ->with('saleItems.saleReturns')->lazyById(100);

        foreach ($orders as $order) {
            $completed++;
            $total = BigDecimal::of($order->total());
            $netSales = $netSales->plus($total);
            $date = ($order->completed_at ?? $order->sale_date)->timezone(Sale::STORE_TIMEZONE)->toDateString();
            if (isset($days[$date])) {
                $days[$date]['completed']++;
                $days[$date]['salesCents'] += $total->multipliedBy(100)->toInt();
            }

            foreach ($order->saleItems->flatMap->saleReturns as $return) {
                $refund = BigDecimal::of($return->refund_amount);
                $netSales = $netSales->minus($refund);
                $returnDate = $return->returned_at->timezone(Sale::STORE_TIMEZONE)->toDateString();
                if (isset($days[$returnDate])) {
                    $days[$returnDate]['refundCents'] += $refund->multipliedBy(100)->toInt();
                }
            }
        }

        return [
            'completed' => $completed,
            'netSales' => (string) $netSales,
            'dailySales' => array_values($days),
        ];
    }

    public function inventory(Request $request): View
    {
        $search = $request->string('q')->trim()->toString();
        $status = $request->boolean('low') ? 'low' : $request->string('status')->toString();
        $products = $this->products($this->salesReady(), $search);

        $products = match ($status) {
            'in-stock' => $products->where('low', false),
            'low' => $products->where('low', true),
            'out-of-stock' => $products->where('stock', '<=', 0),
            default => $products,
        };

        return view('dashboard.inventory', compact('products', 'search', 'status'));
    }

    private function salesReady(): bool
    {
        return class_exists(Sale::class) && Schema::hasTable('sale_returns');
    }

    /** @return Collection<int, array{product: Product, stock: int, low: bool}> */
    private function products(bool $salesReady, string $search = ''): Collection
    {
        if (! class_exists(Product::class) || ! Schema::hasTable('stock_adjustments')) {
            return collect();
        }

        return Product::activeInventory($salesReady, $search)->sortBy('stock')->sortByDesc('low')->values();
    }
}
