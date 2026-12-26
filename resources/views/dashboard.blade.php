<x-app-layout>
    <x-slot name="header">
        <div>
            <h1>Dashboard</h1>
            <p>Welcome, {{ auth()->user()->name }}</p>
        </div>
        <span class="store-date"><x-store-icon name="calendar" />{{ now('Asia/Manila')->format('l, M j, Y') }}</span>
    </x-slot>

    <section class="summary-grid" aria-label="Store totals">
        @foreach ([
            ['inventory', 'Active products', $products->count(), route('dashboard.inventory')],
            ['alert', 'Low stock', $lowCount, route('dashboard.inventory', ['low' => 1])],
            ['sales', 'Completed sales', $completed, route('dashboard.sales', ['status' => 'completed'])],
            ['money', 'Net sales', '₱'.number_format((float) $netSales, 2), route('dashboard.sales', ['status' => 'completed'])],
        ] as [$icon, $label, $value, $url])
            <a class="metric panel" href="{{ $url }}">
                <span class="metric-label">{{ $label }}</span>
                <span class="metric-icon icon-{{ $icon }}"><x-store-icon :name="$icon" /></span>
                <strong>{{ $value }}</strong>
            </a>
        @endforeach
    </section>

    <div class="overview-grid">
        <section class="panel">
            <div class="panel-title">
                <h2>Stock levels</h2>
                <a class="inline-link" href="{{ route('dashboard.inventory') }}">Inventory <x-store-icon name="arrow" /></a>
            </div>
            <x-stock-list :products="$products->take(10)" compact />
        </section>
        <section class="panel">
            <div class="panel-title">
                <h2>Recent sales</h2>
                <a class="inline-link" href="{{ route('dashboard.sales') }}">All sales <x-store-icon name="arrow" /></a>
            </div>
            <x-sale-list :sales="$sales" :ready="$salesReady" compact />
        </section>
    </div>
</x-app-layout>
