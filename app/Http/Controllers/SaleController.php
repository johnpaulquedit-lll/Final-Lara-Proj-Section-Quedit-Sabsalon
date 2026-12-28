<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaleRequest;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SaleController extends Controller
{
    public function index(Request $request): View
    {
        $search = $request->string('q')->trim()->toString();
        $status = $request->string('status')->toString();
        $salesReady = Schema::hasTable('sale_returns');
        $sales = null;

        if ($salesReady) {
            $sales = Sale::query()->with('customer')->latest('sale_date')->latest('id')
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

    public function create(): View
    {
        return $this->form(new Sale);
    }

    public function store(SaleRequest $request): RedirectResponse
    {
        $sale = $this->saveSale($request, new Sale);

        return to_route('sales.show', $sale)->with('success', $sale->status === Sale::DRAFT ? 'Draft saved.' : 'Sale completed.');
    }

    public function show(Sale $sale): View
    {
        $sale->load(['customer', 'user', 'saleItems.product', 'saleItems.saleReturns.user', 'payments.user']);

        return view('sales.show', ['sale' => $sale]);
    }

    public function edit(Sale $sale): View
    {
        abort_unless($sale->status === Sale::DRAFT, 403);

        return $this->form($sale);
    }

    public function update(SaleRequest $request, Sale $sale): RedirectResponse
    {
        $sale = $this->saveSale($request, $sale);

        return to_route('sales.show', $sale)->with('success', $sale->status === Sale::DRAFT ? 'Draft updated.' : 'Sale completed.');
    }

    public function cancel(Sale $sale): RedirectResponse
    {
        $changed = Sale::query()->whereKey($sale)->where('status', Sale::DRAFT)->update(['status' => Sale::CANCELLED]);
        abort_unless($changed, 403);

        return to_route('sales.show', $sale)->with('success', 'Draft cancelled. Stock is unchanged.');
    }

    public function destroy(Sale $sale): RedirectResponse
    {
        $sale->delete();

        return to_route('sales.index')->with('success', 'Sale deleted. Stock and sales totals have been recalculated.');
    }

    private function form(Sale $sale): View
    {
        $lines = $sale->exists ? $sale->saleItems->keyBy('product_id') : collect();
        $products = Product::activeInventory()->map(function (array $row) use ($lines): array {
            $product = $row['product'];

            return [
                'id' => $product->id,
                'label' => $product->name.' · '.$product->sku,
                'price' => $lines->get($product->id)?->unit_price ?? $product->selling_price,
                'available' => $row['stock'],
                'unit' => $product->unit->code,
            ];
        })->keyBy('id');

        $items = $lines->map(fn (SaleItem $line) => $line->only('product_id', 'quantity', 'line_discount'))->values();
        $customers = Customer::query()->orderBy('name')->orderBy('id')->get(['id', 'name', 'phone']);

        return view('sales.form', compact('sale', 'customers', 'products', 'items'));
    }

    private function saveSale(SaleRequest $request, Sale $sale): Sale
    {
        $data = $request->validated();
        $userId = $request->user()->id;

        return DB::transaction(function () use ($sale, $data, $userId): Sale {
            if ($sale->exists) {
                $sale = Sale::query()->lockForUpdate()->findOrFail($sale->id);
                abort_unless($sale->status === Sale::DRAFT, 403);
            } else {
                $date = now();
                $sale = new Sale([
                    'user_id' => $userId,
                    'sale_number' => 'S-'.$date->copy()->timezone(Sale::STORE_TIMEZONE)->format('ymd').'-'.Str::upper(Str::random(8)),
                    'sale_date' => $date,
                ]);
            }

            $productIds = array_column($data['items'], 'product_id');
            $products = Product::query()->whereKey($productIds)->where('is_active', true)
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $previous = $sale->exists ? $sale->saleItems->values() : collect();
            $prices = $previous->pluck('unit_price', 'product_id');
            $removed = $previous->slice(count($data['items']));
            if ($removed->isNotEmpty()) {
                Gate::authorize('delete-records');
            }
            $completing = $data['status'] === Sale::COMPLETED;
            $lines = [];
            $total = BigDecimal::of('0.00');

            foreach ($data['items'] as $index => $input) {
                $product = $products->get($input['product_id']);
                if (! $product) {
                    throw ValidationException::withMessages(["items.{$index}.product_id" => 'Select an active product.']);
                }

                if ($completing) {
                    $available = $product->stockOnHand();
                    if ($input['quantity'] > $available) {
                        throw ValidationException::withMessages([
                            "items.{$index}.quantity" => "Only {$available} of {$product->name} are available. Reduce the quantity or save a draft.",
                        ]);
                    }
                }

                $line = $previous->get($index) ?? new SaleItem;
                $line->fill([
                    'product_id' => $product->id,
                    'unit_price' => $prices->get($product->id, $product->selling_price),
                    'quantity' => $input['quantity'],
                    'line_discount' => $input['line_discount'] ?? '0.00',
                ]);
                $lineTotal = $line->lineTotal();
                if ($lineTotal->isNegative()) {
                    throw ValidationException::withMessages([
                        "items.{$index}.line_discount" => "The discount exceeds the price of {$product->name}.",
                    ]);
                }

                $total = $total->plus($lineTotal);
                $lines[] = $line;
            }

            if ($total->isGreaterThan('9999999999.99')) {
                throw ValidationException::withMessages(['items' => 'The sale exceeds the maximum payment amount.']);
            }
            if ($completing && isset($data['quoted_total']) && ! $total->isEqualTo($data['quoted_total'])) {
                throw ValidationException::withMessages(['items' => 'Prices have changed. Review the updated total before completing the sale.']);
            }
            if (isset($data['cash_received']) && $total->isGreaterThan($data['cash_received'])) {
                throw ValidationException::withMessages(['cash_received' => 'Cash received is less than the sale total. Collect the remaining amount or save a draft.']);
            }

            $customerId = $data['customer_id'] ?? null;
            if (isset($data['customer_name'])) {
                $customerId = Customer::query()->create([
                    'name' => $data['customer_name'],
                    'address' => $data['delivery_address'] ?? null,
                ])->id;
            }

            $sale->fill([
                'customer_id' => $customerId,
                'status' => $data['status'],
                'fulfillment' => $data['fulfillment'],
                'delivery_address' => $data['delivery_address'] ?? null,
                'completed_at' => $completing ? now() : null,
            ])->save();

            foreach ($removed as $removedLine) {
                $removedLine->delete();
            }
            $sale->saleItems()->saveMany($lines);

            if ($completing && ! $total->isZero()) {
                $sale->payments()->create([
                    'user_id' => $userId,
                    'method' => $data['payment_method'],
                    'amount' => (string) $total,
                    'reference_no' => $data['payment_method'] === Payment::CASH ? null : ($data['reference_no'] ?? null),
                    'paid_at' => $sale->completed_at,
                ]);
            }

            return $sale;
        }, 3);
    }
}
