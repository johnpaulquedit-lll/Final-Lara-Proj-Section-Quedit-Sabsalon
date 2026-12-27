@props(['sales', 'ready', 'compact' => false])

@if (! $ready)
    <p class="empty-state">Sales will appear here once the sales database is set up.</p>
@elseif ($sales->isEmpty())
    <p class="empty-state">{{ $compact ? 'No sales recorded yet.' : 'No sales match these filters.' }}</p>
@else
    <div class="sale-list">
        @foreach ($sales as $sale)
            @php($localDate = $sale->sale_date->timezone($sale::STORE_TIMEZONE))
            @if ($compact)
                <a class="sale-row" href="{{ route('sales.show', $sale) }}">
            @else
                <details @if ($sales->total() === 1) open @endif>
                    <summary class="sale-row">
            @endif
                <div class="min-w-0">
                    <strong class="block truncate">{{ $sale->customer?->name ?? 'Walk-in' }}</strong>
                    <small>{{ $sale->sale_number }} · <time datetime="{{ $localDate->toDateString() }}">{{ $localDate->format('M j') }}<span class="narrow-hide">, {{ $localDate->year }}</span></time></small>
                </div>
                <span class="badge {{ $sale->status === 'completed' ? 'good' : '' }}">{{ ucfirst($sale->status) }}</span>
                <strong class="sale-total">₱{{ number_format((float) $sale->total(), 2) }}</strong>
            @if ($compact)
                </a>
            @else
                        <x-store-icon name="down" />
                    </summary>
                    <div class="sale-lines">
                        <p>{{ ucfirst($sale->fulfillment) }} · Recorded by {{ $sale->user->name }}</p>
                        @foreach ($sale->saleItems as $item)
                            <p>{{ $item->product->name }} · {{ $item->quantity }} × ₱{{ number_format((float) $item->unit_price, 2) }}
                                @if ((float) $item->line_discount > 0)
                                    · ₱{{ number_format((float) $item->line_discount, 2) }} discount
                                @endif
                            </p>
                            @foreach ($item->saleReturns as $return)
                                <p>Returned {{ $return->quantity }} · Restocked {{ $return->restock_qty }} · Refunded ₱{{ number_format((float) $return->refund_amount, 2) }}</p>
                            @endforeach
                        @endforeach
                        @forelse ($sale->payments as $payment)
                            <p>Paid ₱{{ number_format((float) $payment->amount, 2) }} by {{ $payment->method === 'gcash' ? 'GCash' : $payment->method }}</p>
                        @empty
                            <p>No payments recorded.</p>
                        @endforelse
                        <div class="flex flex-wrap gap-5 mt-3">
                            <a class="inline-link" href="{{ route('sales.show', $sale) }}">View sale <x-store-icon name="arrow" /></a>
                            @if ($sale->status === 'draft')
                                <a class="inline-link" href="{{ route('sales.edit', $sale) }}">Edit draft</a>
                            @endif
                        </div>
                    </div>
                </details>
            @endif
        @endforeach
    </div>
@endif
