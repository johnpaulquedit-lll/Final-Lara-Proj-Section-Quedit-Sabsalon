<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProductRequest;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function index(Request $request): View
    {
        $search = $request->string('q')->trim()->toString();
        $status = $request->string('status')->toString();

        $products = Product::query()->with(['brand', 'category', 'unit'])
            ->when(in_array($status, ['active', 'inactive'], true),
                fn (Builder $query) => $query->where('is_active', $status === 'active'))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->whereLike('name', "%{$search}%")
                        ->orWhereLike('sku', "%{$search}%")
                        ->orWhereLike('model', "%{$search}%")
                        ->orWhereHas('brand', fn (Builder $brand) => $brand->whereLike('name', "%{$search}%"))
                        ->orWhereHas('category', fn (Builder $category) => $category->whereLike('name', "%{$search}%"));
                });
            })
            ->orderBy('name')->orderBy('id')->paginate(10)->withQueryString();

        return view('products.index', compact('products', 'search', 'status'));
    }

    public function create(): View
    {
        return $this->form(new Product);
    }

    public function store(ProductRequest $request): RedirectResponse
    {
        $product = Product::query()->create($request->validated());

        return to_route('products.show', $product)->with('success', 'Product created.');
    }

    public function show(Product $product): View
    {
        return view('products.show', [
            'product' => $product->load(['brand', 'category', 'unit']),
            'stock' => $product->stockOnHand(),
        ]);
    }

    public function edit(Product $product): View
    {
        return $this->form($product);
    }

    public function update(ProductRequest $request, Product $product): RedirectResponse
    {
        $product->update($request->validated());

        return to_route('products.show', $product)->with('success', 'Product updated.');
    }

    public function destroy(Product $product): RedirectResponse
    {
        $product->delete();

        return to_route('products.index')->with('success', 'Product deleted.');
    }

    private function form(Product $product): View
    {
        return view('products.form', [
            'product' => $product,
            'categories' => Category::query()->orderBy('name')->get(),
            'brands' => Brand::query()->orderBy('name')->get(),
            'units' => Unit::query()->orderBy('name')->get(),
        ]);
    }
}
