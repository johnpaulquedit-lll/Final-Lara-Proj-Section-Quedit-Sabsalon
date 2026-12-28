<x-app-layout>
    <x-slot name="title">{{ $product->name }}</x-slot>
    <x-slot name="header">
        <div class="min-w-0 wrap-anywhere">
            <h1>{{ $product->name }}</h1>
            <p>{{ $product->sku }}</p>
        </div>
        <a class="inline-link shrink-0" href="{{ route('products.index') }}">All products <x-store-icon name="arrow" /></a>
    </x-slot>

    <section class="panel account-form" x-data>
        <dl class="field-grid">
            <div>
                <dt>Selling price</dt>
                <dd>₱{{ number_format($product->selling_price, 2) }} per {{ $product->unit->code }}</dd>
            </div>
            <div>
                <dt>Status</dt>
                <dd><span class="badge {{ $product->is_active ? 'good' : '' }}">{{ $product->is_active ? 'Active' : 'Inactive' }}</span></dd>
            </div>
            <div><dt>Category</dt><dd>{{ $product->category->name }}</dd></div>
            <div><dt>Unit</dt><dd>{{ $product->unit->name }} ({{ $product->unit->code }})</dd></div>
            <div><dt>Brand</dt><dd>{{ $product->brand?->name ?? 'No brand' }}</dd></div>
            <div><dt>Model</dt><dd>{{ $product->model ?? '—' }}</dd></div>
            <div>
                <dt>On hand</dt>
                <dd>
                    {{ $stock }} {{ $product->unit->code }}
                    @if ($stock <= $product->reorder_level)
                        <span class="badge warning">{{ $stock <= 0 ? 'Out of stock' : 'Low stock' }}</span>
                    @endif
                </dd>
            </div>
            <div><dt>Reorder level</dt><dd>{{ $product->reorder_level }} {{ $product->unit->code }}</dd></div>
        </dl>
        <div class="actions">
            @can('delete-records')
                <button type="button" class="store-button danger mr-auto" @click="$refs.confirmDelete.showModal()">Delete product</button>
                <dialog x-ref="confirmDelete" class="panel confirmation" aria-labelledby="confirm-title">
                    <h2 id="confirm-title">Delete this product?</h2>
                    <p>{{ $product->name }} ({{ $product->sku }}) will leave the catalog and inventory. Past transactions will remain, and the SKU will stay reserved.</p>
                    <form action="{{ route('products.destroy', $product) }}" method="POST" class="actions">
                        @csrf
                        @method('DELETE')
                        <button class="store-button" type="button" @click="$refs.confirmDelete.close()" autofocus>Cancel</button>
                        <button class="store-button danger" type="submit">Delete product</button>
                    </form>
                </dialog>
            @endcan
            <a class="store-button" href="{{ route('inventory.history', ['product' => $product->id]) }}">Stock history</a>
            @if ($product->is_active)
                <a class="store-button" href="{{ route('adjustments.create', ['product' => $product->id]) }}">Adjust stock</a>
            @endif
            <a class="store-button primary" href="{{ route('products.edit', $product) }}">Edit product</a>
        </div>
    </section>
</x-app-layout>
