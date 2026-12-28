<?php

namespace App\Http\Controllers;

use App\Models\GoodsReceipt;
use App\Models\Product;
use App\Models\ReceiptItem;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class GoodsReceiptController extends Controller
{
    public function index(Request $request): View
    {
        $search = $request->string('q')->trim()->toString();
        $status = $request->string('status')->toString();
        $receipts = GoodsReceipt::query()->with('supplier')->withCount('receiptItems')
            ->when(in_array($status, [GoodsReceipt::DRAFT, GoodsReceipt::POSTED], true),
                fn (Builder $query) => $query->where('status', $status))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->whereLike('supplier_ref', "%{$search}%")
                        ->orWhereHas('supplier', fn (Builder $supplier) => $supplier->whereLike('name', "%{$search}%"));
                });
            })
            ->latest('received_at')->latest('id')->paginate(10)->withQueryString();

        return view('dashboard.receipts', compact('receipts', 'search', 'status'));
    }

    public function create(): View
    {
        return $this->form(new GoodsReceipt);
    }

    public function edit(GoodsReceipt $receipt): View
    {
        abort_unless($receipt->status === GoodsReceipt::DRAFT, 403);

        return $this->form($receipt);
    }

    private function form(GoodsReceipt $receipt): View
    {
        return view('dashboard.receive', [
            'receipt' => $receipt,
            'items' => $receipt->receiptItems()->orderBy('id')->get(['product_id', 'quantity', 'unit_cost']),
            'suppliers' => Supplier::query()->orderBy('name')->get(),
            'products' => Product::query()->where('is_active', true)->with('unit')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->save($request, new GoodsReceipt);
    }

    public function update(Request $request, GoodsReceipt $receipt): RedirectResponse
    {
        return $this->save($request, $receipt);
    }

    private function save(Request $request, GoodsReceipt $receipt): RedirectResponse
    {
        $data = $request->validate([
            'supplier_id' => ['required', 'integer', 'min:1'],
            'supplier_ref' => ['required', 'string', 'max:255'],
            'status' => ['required', Rule::in([GoodsReceipt::DRAFT, GoodsReceipt::POSTED])],
            'items' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'items.*' => ['required', 'array:product_id,quantity,unit_cost'],
            'items.*.product_id' => ['required', 'integer', 'min:1', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'between:1,4294967295'],
            'items.*.unit_cost' => ['required', 'regex:/^\d{1,10}(?:\.\d{1,2})?$/D'],
        ], [
            'items.*.product_id.distinct' => 'Combine quantities for the same product into one line.',
            'items.*.unit_cost.regex' => 'Enter a non-negative cost with up to two decimal places for item :position.',
        ], [
            'supplier_ref' => 'supplier reference',
            'items.*.product_id' => 'product on line :position',
            'items.*.quantity' => 'quantity on line :position',
            'items.*.unit_cost' => 'unit cost on line :position',
        ]);

        $receipt = DB::transaction(function () use ($data, $request, $receipt): GoodsReceipt {
            if ($receipt->exists) {
                $receipt = GoodsReceipt::query()->lockForUpdate()->findOrFail($receipt->id);
                abort_unless($receipt->status === GoodsReceipt::DRAFT, 403);
            }

            $supplier = Supplier::query()->lockForUpdate()->find($data['supplier_id']);
            if (! $supplier) {
                throw ValidationException::withMessages(['supplier_id' => 'Select an existing supplier.']);
            }

            $duplicates = $supplier->goodsReceipts()->where('supplier_ref', $data['supplier_ref']);
            if ($receipt->exists) {
                $duplicates->whereKeyNot($receipt->id);
            }
            if ($duplicates->exists()) {
                throw ValidationException::withMessages(['supplier_ref' => 'This supplier reference is already on file. Check Receipts before entering it again.']);
            }

            $this->checkProducts(array_column($data['items'], 'product_id'));
            $previous = $receipt->receiptItems()->orderBy('id')->get();
            $removed = $previous->slice(count($data['items']));
            if ($removed->isNotEmpty()) {
                Gate::authorize('delete-records');
            }

            $now = now();
            $receipt->fill([
                'supplier_id' => $supplier->id,
                'supplier_ref' => $data['supplier_ref'],
                'user_id' => $receipt->user_id ?? $request->user()->id,
                'status' => $data['status'],
                'received_at' => $receipt->received_at ?? $now,
                'posted_at' => $data['status'] === GoodsReceipt::POSTED ? $now : null,
            ])->save();

            foreach ($removed as $line) {
                $line->delete();
            }
            foreach ($data['items'] as $index => $input) {
                $line = $previous->get($index) ?? new ReceiptItem;
                $receipt->receiptItems()->save($line->fill($input));
            }

            return $receipt;
        }, 3);

        return to_route('receipts.show', $receipt)->with('success', $receipt->status === GoodsReceipt::POSTED
            ? 'Receipt posted. Stock updated.' : 'Draft saved. Post the receipt to add stock.');
    }

    public function show(GoodsReceipt $receipt): View
    {
        return view('dashboard.receipt', [
            'receipt' => $receipt->load(['supplier', 'user', 'receiptItems.product.unit']),
        ]);
    }

    public function post(GoodsReceipt $receipt): RedirectResponse
    {
        DB::transaction(function () use ($receipt): void {
            $draft = GoodsReceipt::query()->lockForUpdate()->findOrFail($receipt->id);
            if ($draft->status !== GoodsReceipt::DRAFT) {
                throw ValidationException::withMessages(['receipt' => 'This receipt has already been posted.']);
            }

            $this->checkProducts($draft->receiptItems()->pluck('product_id')->all());
            $draft->update(['status' => GoodsReceipt::POSTED, 'posted_at' => now()]);
        }, 3);

        return to_route('receipts.show', $receipt)->with('success', 'Receipt posted. Stock updated.');
    }

    /** @param list<int|string> $ids */
    private function checkProducts(array $ids): void
    {
        $products = Product::query()->whereKey($ids)->where('is_active', true)
            ->orderBy('id')->lockForUpdate()->get(['id']);

        if ($ids === [] || $products->count() !== count($ids)) {
            throw ValidationException::withMessages(['items' => 'Each line must have a different active product.']);
        }
    }
}
