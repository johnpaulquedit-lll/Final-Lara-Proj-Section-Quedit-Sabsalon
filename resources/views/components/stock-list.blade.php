@props(['products', 'compact' => false])

@if ($products->isEmpty())
    <p class="empty-state">{{ $compact ? 'No active products yet.' : 'No products match these filters.' }}</p>
@elseif ($compact)
    @php
        $maximum = max(1, $products->max('stock'), $products->max('product.reorder_level'));
    @endphp
    <div class="levels">
        <div class="level-legend">
            <span><i></i>On hand</span>
            <span class="low"><i></i>Low stock</span>
            <span><i class="threshold"></i>Reorder level</span>
        </div>
        @foreach ($products as $row)
            @php($product = $row['product'])
            <a class="level-row {{ $row['low'] ? 'low' : '' }}" href="{{ route('dashboard.inventory', ['q' => $product->sku]) }}">
                <span class="truncate" title="{{ $product->name }}">{{ $product->name }}</span>
                <span class="meter" aria-hidden="true">
                    <span style="width: {{ max(0, $row['stock']) / $maximum * 100 }}%"></span>
                    <i style="left: {{ $product->reorder_level / $maximum * 100 }}%"></i>
                </span>
                <strong>{{ $row['stock'] }}</strong>
                <span class="sr-only">on hand, reorder at {{ $product->reorder_level }}. {{ $row['low'] ? 'Low stock' : 'In stock' }}</span>
            </a>
        @endforeach
    </div>
@else
    <div class="table-wrap">
        <table class="store-table">
            <thead><tr><th>Product</th><th class="narrow-hide">Category</th><th>On hand</th><th>Reorder at</th><th>Status</th></tr></thead>
            <tbody>
                @foreach ($products as $row)
                    @php($product = $row['product'])
                    <tr>
                        <td>
                            <a class="font-semibold" href="{{ route('products.show', $product) }}">{{ $product->name }}</a>
                            <small>{{ $product->sku }}</small>
                        </td>
                        <td class="narrow-hide">{{ $product->category->name }}</td>
                        <td><a class="inline-link" href="{{ route('inventory.history', ['product' => $product->id]) }}"
                               aria-label="Stock history for {{ $product->sku }}, {{ $row['stock'] }} on hand">{{ $row['stock'] }} {{ $product->unit->code }}</a></td>
                        <td>{{ $product->reorder_level }}</td>
                        <td><span class="badge {{ $row['low'] ? 'warning' : 'good' }}">{{ $row['stock'] <= 0 ? 'Out of stock' : ($row['low'] ? 'Low stock' : 'In stock') }}</span></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
