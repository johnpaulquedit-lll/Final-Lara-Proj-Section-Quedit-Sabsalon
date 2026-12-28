<x-app-layout>
    <x-slot name="title">Inventory</x-slot>
    <x-slot name="header">
        <div class="flex w-full flex-wrap items-center justify-between gap-4">
            <div>
                <h1>Inventory</h1>
                <p id="result-count" role="status">{{ $products->count() }} {{ Str::plural('product', $products->count()) }} {{ $search !== '' || $status !== '' ? 'found' : 'in active inventory' }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('adjustments.create') }}" class="store-button">Adjust stock</a>
                <a href="{{ route('receipts.create') }}" class="store-button primary"><x-store-icon name="plus" />Receive stock</a>
            </div>
        </div>
    </x-slot>
    <x-inventory-nav />
    <section class="panel">
        <x-store-search :action="route('dashboard.inventory')" :search="$search" placeholder="Search by name or SKU" :live="true">
            <select name="status" aria-label="Stock status">
                <option value="">All stock levels</option>
                <option value="in-stock" @selected($status === 'in-stock')>In stock</option>
                <option value="low" @selected($status === 'low')>Low or out of stock</option>
                <option value="out-of-stock" @selected($status === 'out-of-stock')>Out of stock</option>
            </select>
        </x-store-search>
        <div id="search-results">
            <x-stock-list :products="$products" />
        </div>
    </section>
</x-app-layout>
