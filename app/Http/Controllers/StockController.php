<?php

namespace App\Http\Controllers;

use App\Models\GoodsReceipt;
use App\Models\Product;
use App\Models\Sale;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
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
        $products = Product::withTrashed()->orderBy('name')->get(['id', 'sku', 'name', 'unit_id', 'deleted_at']);
        $selected = $productId ? $products->where('id', $productId) : $products;
        $selected->load([
            'unit:id,code',
            'receiptItems' => fn (HasMany $items) => $items
                ->whereRelation('goodsReceipt', 'status', GoodsReceipt::POSTED)
                ->with(['goodsReceipt.supplier:id,name', 'goodsReceipt.user:id,name']),
            'saleItems' => fn (HasMany $items) => $items
                ->whereIn('sale_id', Sale::query()->select('id')->where('status', Sale::COMPLETED))
                ->with(['sale.user:id,name', 'saleReturns.user:id,name']),
            'stockAdjustments.user:id,name',
        ]);

        $movements = $selected->toBase()->flatMap(fn (Product $product) => $this->movements($product))
            ->sortBy([['occurred_at', 'asc'], ['priority', 'asc'], ['entry_id', 'asc']]);

        $balances = [];
        foreach ($movements as $entry) {
            $balances[$entry->product_id] = ($balances[$entry->product_id] ?? 0) + $entry->delta;
            $entry->balance = $balances[$entry->product_id];
        }

        $page = LengthAwarePaginator::resolveCurrentPage();
        $perPage = 20;

        return view('dashboard.history', [
            'movements' => (new LengthAwarePaginator(
                $movements->reverse()->forPage($page, $perPage)->values(),
                $movements->count(),
                $perPage,
                $page,
                ['path' => $request->url()],
            ))->withQueryString(),
            'productId' => $productId,
            'products' => $products,
        ]);
    }

    /** @return Collection<int, \stdClass> */
    private function movements(Product $product): Collection
    {
        $entries = collect();
        foreach ($product->receiptItems as $item) {
            $receipt = $item->goodsReceipt;
            $entries->push((object) [
                'kind' => 'Delivery', 'entry_id' => $item->id, 'priority' => 1,
                'occurred_at' => $receipt->posted_at ?? $receipt->received_at,
                'delta' => $item->quantity, 'operator' => $receipt->user->name,
                'source_id' => $receipt->id, 'reference' => $receipt->supplier_ref,
                'detail' => $receipt->supplier->name,
            ]);
        }

        foreach ($product->saleItems as $item) {
            $sale = $item->sale;
            $entries->push((object) [
                'kind' => 'Sale', 'entry_id' => $item->id, 'priority' => 2,
                'occurred_at' => $sale->completed_at ?? $sale->sale_date,
                'delta' => -$item->quantity, 'operator' => $sale->user->name,
                'source_id' => $sale->id, 'reference' => $sale->sale_number,
                'detail' => null,
            ]);

            foreach ($item->saleReturns as $return) {
                if ($return->restock_qty > 0) {
                    $entries->push((object) [
                        'kind' => 'Restock', 'entry_id' => $return->id, 'priority' => 3,
                        'occurred_at' => $return->returned_at,
                        'delta' => $return->restock_qty, 'operator' => $return->user->name,
                        'source_id' => $sale->id, 'reference' => $sale->sale_number,
                        'detail' => $return->reason,
                    ]);
                }
            }
        }

        foreach ($product->stockAdjustments as $adjustment) {
            $entries->push((object) [
                'kind' => 'Adjustment', 'entry_id' => $adjustment->id, 'priority' => 4,
                'occurred_at' => $adjustment->adjusted_at,
                'delta' => $adjustment->qty_change, 'operator' => $adjustment->user->name,
                'source_id' => null, 'reference' => null, 'detail' => $adjustment->reason,
            ]);
        }

        foreach ($entries as $entry) {
            $entry->product_id = $product->id;
            $entry->name = $product->name;
            $entry->sku = $product->sku;
            $entry->code = $product->unit->code;
            $entry->deleted_at = $product->deleted_at;
        }

        return $entries;
    }
}
