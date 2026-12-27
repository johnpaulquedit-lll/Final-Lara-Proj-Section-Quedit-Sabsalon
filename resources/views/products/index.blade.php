<x-app-layout>
    <x-slot name="title">Products</x-slot>
    <x-slot name="header">
        <div>
            <h1>Products</h1>
            <p id="result-count" role="status">{{ $products->total() }} {{ Str::plural('product', $products->total()) }} {{ $search !== '' || $status !== '' ? 'found' : 'in the catalog' }}</p>
        </div>
        <a class="store-button primary" href="{{ route('products.create') }}"><x-store-icon name="plus" />Add product</a>
    </x-slot>

    <section class="panel catalog">
        <x-store-search :action="route('products.index')" :search="$search" placeholder="Name, SKU or brand" :live="true">
            <select name="status" aria-label="Product status">
                <option value="">All statuses</option>
                <option value="active" @selected($status === 'active')>Active</option>
                <option value="inactive" @selected($status === 'inactive')>Inactive</option>
            </select>
        </x-store-search>

        <div id="search-results">
            @if ($products->isEmpty())
                <p class="empty-state">
                    @if ($search !== '' || $status !== '')
                        No products match these filters.
                    @else
                        Your catalog is empty. <a class="inline-link" href="{{ route('products.create') }}">Add your first product</a>
                    @endif
                </p>
            @else
                <div class="table-wrap">
                    <table class="store-table">
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th class="catalog-category">Category</th>
                                <th class="catalog-brand">Brand</th>
                                <th class="text-right">Price</th>
                                <th>Status</th>
                                <th><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($products as $product)
                                <tr>
                                    <td>
                                        <a class="font-semibold" href="{{ route('products.show', $product) }}">{{ $product->name }}</a>
                                        <small>{{ $product->sku }}</small>
                                    </td>
                                    <td class="catalog-category">{{ $product->category->name }}</td>
                                    <td class="catalog-brand">{{ $product->brand?->name ?? '—' }}</td>
                                    <td class="text-right">
                                        ₱{{ number_format($product->selling_price, 2) }}
                                        <small>per {{ $product->unit->code }}</small>
                                    </td>
                                    <td><span class="badge {{ $product->is_active ? 'good' : '' }}">{{ $product->is_active ? 'Active' : 'Inactive' }}</span></td>
                                    <td class="text-right">
                                        <a class="inline-link" href="{{ route('products.show', $product) }}" aria-label="View {{ $product->name }}">
                                            <span class="narrow-hide">View</span><x-store-icon name="arrow" />
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($products->hasPages())
                    <div class="pagination">{{ $products->links() }}</div>
                @endif
            @endif
        </div>
    </section>
</x-app-layout>
