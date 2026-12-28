<?php

namespace App\Http\Controllers;

use App\Models\GoodsReceipt;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockAdjustment;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class StockController extends Controller
{
    public function create(): View
    {
        return view('dashboard.adjustment', ['products' => Product::activeInventory()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer', 'min:1'],
            'direction' => ['required', Rule::in(['remove', 'add'])],
            'quantity' => ['required', 'integer', 'between:1,2147483647'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $product = DB::transaction(function () use ($data, $request): Product {
            $product = Product::query()->where('is_active', true)->lockForUpdate()->find($data['product_id']);
            if (! $product) {
                throw ValidationException::withMessages(['product_id' => 'Select an active product.']);
            }

            $change = (int) $data['quantity'] * ($data['direction'] === 'remove' ? -1 : 1);
            if ($change < 0 && $product->stockOnHand() < -$change) {
                throw ValidationException::withMessages(['quantity' => 'You cannot remove more units than are on hand.']);
            }

            $product->stockAdjustments()->create([
                'user_id' => $request->user()->id,
                'qty_change' => $change,
                'reason' => $data['reason'],
                'adjusted_at' => now(),
            ]);

            return $product;
        }, 3);

        return to_route('inventory.history', ['product' => $product->id])->with('success', 'Stock adjustment recorded.');
    }

    public function history(Request $request): View
    {
        $productId = $request->integer('product');
        $movements = DB::query()->fromSub($this->movements(), 'moves')
            ->join('products', 'products.id', '=', 'moves.product_id')
            ->join('users', 'users.id', '=', 'moves.user_id')
            ->join('units', 'units.id', '=', 'products.unit_id')
            ->when($productId, fn (Builder $query) => $query->where('moves.product_id', $productId))
            ->select('moves.*', 'products.name', 'products.sku', 'products.deleted_at', 'users.name as operator', 'units.code')
            ->selectRaw('SUM(delta) OVER (PARTITION BY product_id ORDER BY occurred_at, priority, entry_id ROWS UNBOUNDED PRECEDING) AS balance')
            ->orderByDesc('occurred_at')->orderByDesc('priority')->orderByDesc('entry_id')
            ->paginate(20)->withQueryString();

        return view('dashboard.history', [
            'movements' => $movements,
            'productId' => $productId,
            'products' => Product::withTrashed()->orderBy('name')->get(['id', 'sku', 'name', 'deleted_at']),
        ]);
    }

    /** Use the stock-on-hand rules, with a stable order for movements in the same second. */
    private function movements(): Builder
    {
        $receipts = GoodsReceipt::query()->where('goods_receipts.status', GoodsReceipt::POSTED)
            ->join('receipt_items as line', 'line.goods_receipt_id', '=', 'goods_receipts.id')
            ->join('suppliers', 'suppliers.id', '=', 'goods_receipts.supplier_id')
            ->selectRaw("line.product_id, goods_receipts.user_id, COALESCE(posted_at, received_at) AS occurred_at,
                1 AS priority, line.id AS entry_id, 'Delivery' AS kind, line.quantity AS delta,
                goods_receipts.id AS source_id, supplier_ref AS reference, suppliers.name AS detail");

        $completed = Sale::query()->where('sales.status', Sale::COMPLETED)
            ->join('sale_items as line', 'line.sale_id', '=', 'sales.id');
        $sales = (clone $completed)
            ->selectRaw("line.product_id, sales.user_id, COALESCE(completed_at, sale_date),
                2, line.id, 'Sale', -1 * line.quantity, sales.id, sale_number, NULL");

        $returns = $completed->join('sale_returns as r', 'r.sale_item_id', '=', 'line.id')
            ->where('r.restock_qty', '>', 0)
            ->selectRaw("line.product_id, r.user_id, r.returned_at,
                3, r.id, 'Restock', r.restock_qty, sales.id, sale_number, r.reason");

        $adjustments = StockAdjustment::query()
            ->selectRaw("product_id, user_id, adjusted_at, 4, id, 'Adjustment', qty_change, NULL, NULL, reason");

        return $receipts->toBase()->unionAll($sales->toBase())
            ->unionAll($returns->toBase())->unionAll($adjustments->toBase());
    }
}
