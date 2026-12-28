<?php

namespace App\Http\Controllers;

use App\Http\Requests\SupplierRequest;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class SupplierController extends Controller
{
    public function index(Request $request): View
    {
        $search = $request->string('q')->trim()->toString();
        $suppliers = Supplier::query()->withCount('goodsReceipts')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->whereLike('name', "%{$search}%")
                    ->orWhereLike('contact_person', "%{$search}%")
                    ->orWhereLike('email', "%{$search}%")
                    ->orWhereLike('phone', "%{$search}%");
            })
            ->orderBy('name')->orderBy('id')->paginate(10)->withQueryString();

        return view('dashboard.suppliers', compact('suppliers', 'search'));
    }

    public function create(): View
    {
        return view('dashboard.supplier-form', ['supplier' => new Supplier]);
    }

    public function store(SupplierRequest $request): RedirectResponse
    {
        Supplier::query()->create($request->validated());

        return to_route('suppliers.index')->with('success', 'Supplier added.');
    }

    public function edit(Supplier $supplier): View
    {
        return view('dashboard.supplier-form', compact('supplier'));
    }

    public function update(SupplierRequest $request, Supplier $supplier): RedirectResponse
    {
        $supplier->update($request->validated());

        return to_route('suppliers.index')->with('success', 'Supplier updated.');
    }

    public function destroy(Supplier $supplier): RedirectResponse
    {
        return DB::transaction(function () use ($supplier): RedirectResponse {
            $supplier = Supplier::query()->lockForUpdate()->findOrFail($supplier->id);
            if ($supplier->goodsReceipts()->exists()) {
                return to_route('suppliers.edit', $supplier)->withErrors([
                    'supplier' => 'This supplier has receipts on file and cannot be deleted.',
                ]);
            }

            $supplier->delete();

            return to_route('suppliers.index')->with('success', 'Supplier deleted.');
        }, 3);
    }
}
