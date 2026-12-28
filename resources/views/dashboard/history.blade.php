<x-app-layout>
    <x-slot name="title">Stock history</x-slot>
    <x-slot name="header">
        <div>
            <h1>Stock history</h1>
            <p>{{ $movements->total() }} {{ Str::plural('movement', $movements->total()) }} · Newest first</p>
        </div>
        <a class="store-button" href="{{ route('adjustments.create', ['product' => $productId ?: null]) }}">Adjust stock</a>
    </x-slot>
    <x-inventory-nav />
    <section class="panel">
        <form class="filters" method="GET" action="{{ route('inventory.history') }}">
            <label for="product" class="text-sm font-semibold">Product</label>
            <select id="product" name="product" class="min-w-0 max-w-full truncate sm:max-w-96">
                <option value="">All products</option>
                @foreach ($products as $product)
                    <option value="{{ $product->id }}" @selected($productId === $product->id)>{{ $product->sku }} · {{ $product->name }}{{ $product->trashed() ? ' (archived)' : '' }}</option>
                @endforeach
            </select>
            <button class="store-button" type="submit">Filter</button>
            @if ($productId)
                <a class="inline-link" href="{{ route('inventory.history') }}">Clear filter</a>
            @endif
        </form>
        @if ($movements->isEmpty())
            <p class="empty-state">No stock movements yet. Drafts stay out of the balance until posted or completed.</p>
        @else
            <div class="table-wrap">
                <table class="store-table tabular-nums">
                    <thead>
                        <tr><th>Product</th><th>Movement</th><th class="narrow-hide">Recorded by</th><th class="text-right">Change</th><th class="text-right">On hand</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($movements as $move)
                            <tr>
                                <td>
                                    <a class="font-semibold" href="{{ route('inventory.history', ['product' => $move->product_id]) }}">{{ $move->name }}</a>
                                    <small>{{ $move->sku }}{{ $move->deleted_at ? ' (archived)' : '' }}</small>
                                    <small>{{ \Illuminate\Support\Carbon::parse($move->occurred_at)->timezone(\App\Models\Sale::STORE_TIMEZONE)->format('M j, Y · g:i A') }}</small>
                                </td>
                                <td class="max-w-xs wrap-anywhere">
                                    {{ $move->kind }}
                                    @if ($move->source_id)
                                        <a class="inline-link" href="{{ route($move->kind === 'Delivery' ? 'receipts.show' : 'sales.show', $move->source_id) }}">{{ $move->reference }}</a>
                                    @endif
                                    @if ($move->detail)
                                        <small>{{ $move->detail }}</small>
                                    @endif
                                    <small class="min-[601px]:hidden!">{{ $move->operator }}</small>
                                </td>
                                <td class="narrow-hide wrap-anywhere">{{ $move->operator }}</td>
                                <td class="text-right font-semibold {{ $move->delta > 0 ? 'text-(--green)' : 'text-(--warn)' }}">{{ $move->delta > 0 ? '+' : '' }}{{ $move->delta }}</td>
                                <td class="text-right"><strong>{{ $move->balance }}</strong> {{ $move->code }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($movements->hasPages())
                <div class="pagination">{{ $movements->links() }}</div>
            @endif
        @endif
    </section>
</x-app-layout>
