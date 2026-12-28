<x-app-layout>
    <x-slot name="title">Receipt {{ $receipt->supplier_ref }}</x-slot>
    <x-slot name="header">
        <div class="min-w-0 wrap-anywhere">
            <h1>{{ $receipt->supplier_ref }}</h1>
            <p>{{ $receipt->supplier->name }}</p>
        </div>
        <a class="inline-link shrink-0" href="{{ route('receipts.index') }}">All receipts <x-store-icon name="arrow" /></a>
    </x-slot>
    @if ($errors->any())
        <div role="alert" class="notice error">{{ $errors->first() }}</div>
    @endif
    <div class="sale-workspace">
        <section class="panel">
            <div class="panel-title"><h2>Delivery details</h2><span class="badge {{ $receipt->posted_at ? 'good' : 'warning' }}">{{ ucfirst($receipt->status) }}</span></div>
            <div class="table-wrap">
                <table class="store-table">
                    <thead><tr><th>Product</th><th>Quantity</th><th class="text-right">Unit cost</th></tr></thead>
                    <tbody>
                        @foreach ($receipt->receiptItems as $item)
                            <tr>
                                <td>
                                    <a class="inline-link" href="{{ route('inventory.history', ['product' => $item->product_id]) }}">{{ $item->product->name }}</a>
                                    <small>{{ $item->product->sku }}</small>
                                </td>
                                <td>{{ $item->quantity }} {{ $item->product->unit->code }}</td>
                                <td class="text-right">₱{{ number_format($item->unit_cost, 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
        <section class="panel">
            <div class="panel-title"><h2>Receipt summary</h2></div>
            <div class="sale-stack sale-fields">
                <dl class="sale-totals">
                    <div><dt>Recorded by</dt><dd class="text-right">{{ $receipt->user->name }}</dd></div>
                    <div><dt>Received</dt><dd class="text-right">{{ $receipt->received_at->timezone(\App\Models\Sale::STORE_TIMEZONE)->format('M j, Y · g:i A') }}</dd></div>
                    @if ($receipt->posted_at)
                        <div><dt>Posted</dt><dd class="text-right">{{ $receipt->posted_at->timezone(\App\Models\Sale::STORE_TIMEZONE)->format('M j, Y · g:i A') }}</dd></div>
                    @endif
                    <div class="amount-due"><dt>Total cost</dt><dd>₱{{ number_format($receipt->totalCost(), 2) }}</dd></div>
                </dl>
                @if ($receipt->status === $receipt::DRAFT)
                    <p class="muted">Check the quantities before posting. Posting adds these units to inventory immediately.</p>
                    <form method="POST" action="{{ route('receipts.post', $receipt) }}">
                        @csrf
                        @method('PATCH')
                        <button class="store-button primary w-full" type="submit">Post receipt</button>
                    </form>
                    <a class="store-button" href="{{ route('receipts.edit', $receipt) }}">Edit draft</a>
                @else
                    <a class="store-button" href="{{ route('dashboard.inventory') }}">View inventory</a>
                @endif
            </div>
        </section>
    </div>
</x-app-layout>
