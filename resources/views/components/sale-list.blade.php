@props(['sales', 'ready', 'compact' => false])

@if (! $ready)
    <p class="empty-state">Sales will appear here once the sales database is set up.</p>
@elseif ($sales->isEmpty())
    <p class="empty-state">{{ $compact ? 'No sales recorded yet.' : 'No sales match these filters.' }}</p>
@else
    <div class="sale-list">
        @foreach ($sales as $sale)
            @if ($compact)
                <a class="sale-row" href="{{ route('dashboard.sales', ['q' => $sale->sale_number]) }}">
            @else
                <details @if ($sales->total() === 1) open @endif>
                    <summary class="sale-row">
            @endif
                <div class="min-w-0">
                    <strong class="block truncate">{{ $sale->customer?->name ?? 'Walk-in' }}</strong>
                    <small>{{ $sale->sale_number }} · <time datetime="{{ $sale->sale_date->toDateString() }}">{{ $sale->sale_date->format('M j') }}<span class="narrow-hide">, {{ $sale->sale_date->year }}</span></time></small>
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
                    </div>
                </details>
            @endif
        @endforeach
    </div>
@endif
