<x-app-layout>
    <x-slot name="title">Inventory</x-slot>
    <x-slot name="header">
        <div><h1>Inventory</h1><p>On-hand quantities for active products.</p></div>
    </x-slot>
    <section class="panel">
        <x-store-search :action="route('dashboard.inventory')" :search="$search" placeholder="Search by name or SKU">
            <select name="low" aria-label="Stock status">
                <option value="0">All stock levels</option>
                <option value="1" @selected($low)>Low stock</option>
            </select>
        </x-store-search>
        <x-stock-list :products="$products" />
    </section>
</x-app-layout>
