<?php

namespace App\Http\Controllers;

use App\Models\GoodsReceipt;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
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
        $sales = $salesReady ? $this->saleQuery()->limit(6)->get() : collect();
        $completed = 0;
        $netSales = BigDecimal::of('0.00');

        if ($salesReady) {
            $orders = Sale::query()->where('status', Sale::COMPLETED)
                ->with('saleItems.saleReturns')->lazyById(100);

            foreach ($orders as $order) {
                $completed++;
                $netSales = $netSales->plus($order->total());
                foreach ($order->saleItems->flatMap->saleReturns as $return) {
                    $netSales = $netSales->minus($return->refund_amount);
                }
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

    public function sales(Request $request): View
    {
        $search = $request->string('q')->trim()->toString();
        $status = $request->string('status')->toString();
        $salesReady = $this->salesReady();
        $sales = null;

        if ($salesReady) {
            $sales = $this->saleQuery()
                ->when(in_array($status, [Sale::DRAFT, Sale::COMPLETED, Sale::CANCELLED], true),
                    fn (Builder $query) => $query->where('status', $status))
                ->when($search !== '', function (Builder $query) use ($search): void {
                    $query->where(function (Builder $query) use ($search): void {
                        $query->whereLike('sale_number', "%{$search}%")
                            ->orWhereHas('customer', fn (Builder $customer) => $customer->whereLike('name', "%{$search}%"));

                        if (str_contains('walk-in', strtolower($search))) {
                            $query->orWhereNull('customer_id');
                        }
                    });
                })
                ->with(['saleItems.product', 'saleItems.saleReturns', 'payments', 'user'])
                ->paginate(10)->withQueryString();
        }

        return view('dashboard.sales', compact('sales', 'salesReady', 'search', 'status'));
    }

    private function salesReady(): bool
    {
        return class_exists(Sale::class) && Schema::hasTable('sale_returns');
    }

    /** @return Builder<Sale> */
    private function saleQuery(): Builder
    {
        return Sale::query()->with(['customer', 'saleItems'])->latest('sale_date')->latest('id');
    }

    /** @return Collection<int, array{product: Product, stock: int, low: bool}> */
    private function products(bool $salesReady, string $search = ''): Collection
    {
        if (! class_exists(Product::class) || ! Schema::hasTable('stock_adjustments')) {
            return collect();
        }

        $products = Product::query()->where('is_active', true)->with(['category', 'unit'])
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(fn (Builder $query) => $query->whereLike('name', "%{$search}%")
                    ->orWhereLike('sku', "%{$search}%"));
            })
            ->withSum(['receiptItems as received' => fn (Builder $query) => $query
                ->whereRelation('goodsReceipt', 'status', GoodsReceipt::POSTED)], 'quantity')
            ->withSum('stockAdjustments as adjusted', 'qty_change')
            ->orderBy('name')->get();

        $sold = [];
        if ($salesReady && $products->isNotEmpty()) {
            $items = SaleItem::query()->select(['id', 'product_id', 'quantity'])
                ->whereIn('product_id', $products->modelKeys())
                ->whereIn('sale_id', Sale::query()->select('id')->where('status', Sale::COMPLETED))
                ->withSum('saleReturns as restocked', 'restock_qty')
                ->lazyById(500);

            foreach ($items as $item) {
                $sold[$item->product_id] = ($sold[$item->product_id] ?? 0) + $item->quantity - (int) $item->restocked;
            }
        }

        return $products->map(function (Product $product) use ($sold): array {
            $stock = (int) $product->received + (int) $product->adjusted - ($sold[$product->id] ?? 0);

            return ['product' => $product, 'stock' => $stock, 'low' => $stock <= $product->reorder_level];
        })->sortBy('stock')->sortByDesc('low')->values();
    }
}
