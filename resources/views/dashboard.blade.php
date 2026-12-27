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
                <span class="metric-label">
                    {{ $label }}
                    @if (in_array($icon, ['sales', 'money']))
                        <small>All time</small>
                    @endif
                </span>
                <span class="metric-icon icon-{{ $icon }}"><x-store-icon :name="$icon" /></span>
                <strong>{{ $value }}</strong>
            </a>
        @endforeach
    </section>

    @if ($salesReady)
        <section class="panel sales-trend" aria-labelledby="trend-heading" x-data="salesChart(@js($dailySales))">
            <div class="panel-title">
                <div>
                    <h2 id="trend-heading">Daily net sales</h2>
                    <p class="trend-summary" aria-live="polite" x-cloak>
                        <strong x-text="money(netCents)"></strong>
                        <span x-text="period"></span>
                    </p>
                </div>
                <div class="trend-ranges" role="group" aria-label="Sales period" x-cloak>
                    @foreach ([7, 30, 90] as $days)
                        <button type="button" :aria-pressed="range === {{ $days }}" @click="selectRange({{ $days }})">
                            {{ $days }} days
                        </button>
                    @endforeach
                </div>
            </div>
            <noscript><p class="empty-state">Enable JavaScript to see daily sales.</p></noscript>
            <div class="trend-plot" x-show="hasActivity && !failed" x-cloak>
                <canvas x-ref="canvas" role="img" :aria-label="'Daily net sales for ' + period + '. Open Daily breakdown for exact amounts.'"></canvas>
            </div>
            <p class="empty-state" role="status" x-show="!hasActivity" x-cloak>
                No completed sales or refunds in this period.
            </p>
            <p class="empty-state" role="status" x-show="hasActivity && failed" x-cloak>
                The chart couldn’t load. Open the daily breakdown to see the amounts.
            </p>
            <details class="trend-details" x-show="hasActivity" x-cloak>
                <summary>
                    <span class="inline-link">Daily breakdown <x-store-icon name="down" /></span>
                    <span>Refunds count on the return date.</span>
                </summary>
                <div class="table-wrap" tabindex="0" role="region" aria-label="Daily sales and refunds">
                    <table class="store-table">
                        <caption class="sr-only" x-text="'Days with sales or refunds in Philippine pesos for ' + period"></caption>
                        <thead>
                            <tr>
                                <th scope="col">Date</th>
                                <th scope="col">Sales</th>
                                <th scope="col">Refunds</th>
                                <th scope="col">Net sales</th>
                            </tr>
                        </thead>
                        <tbody>
                            <template x-for="day in activeDays" :key="day.date">
                                <tr>
                                    <th scope="row"><time :datetime="day.date" x-text="day.label"></time></th>
                                    <td x-text="money(day.salesCents)"></td>
                                    <td x-text="money(day.refundCents)"></td>
                                    <td x-text="money(day.netCents)"></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </details>
        </section>
    @endif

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
