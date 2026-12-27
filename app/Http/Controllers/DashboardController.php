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
        $completed = 0;
        $netSales = BigDecimal::of('0.00');

        if ($salesReady) {
            $orders = Sale::query()->where('status', Sale::COMPLETED)
                ->with('saleItems.saleReturns')->lazyById(100);

            foreach ($orders as $order) {
                $completed++;
                $netSales = $netSales->plus($order->netTotal());
            }
        }

        return view('dashboard', [
            'products' => $products,
            'lowCount' => $products->where('low', true)->count(),
            'sales' => $sales,
            'salesReady' => $salesReady,
            'completed' => $completed,
            'netSales' => (string) $netSales,
        ]);
    }

    public function inventory(Request $request): View
    {
        $search = $request->string('q')->trim()->toString();
        $low = $request->boolean('low');
        $products = $this->products($this->salesReady(), $search);

        if ($low) {
            $products = $products->where('low', true);
        }

        return view('dashboard.inventory', compact('products', 'search', 'low'));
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
