<x-app-layout>
    <x-slot name="title">{{ $sale->sale_number }}</x-slot>
    <x-slot name="header">
        <div class="min-w-0 wrap-anywhere">
            <h1>{{ $sale->sale_number }}</h1>
            <p>{{ $sale->sale_date->timezone($sale::STORE_TIMEZONE)->format('M j, Y') }} · Recorded by {{ $sale->user->name }}</p>
        </div>
        <a class="inline-link shrink-0" href="{{ route('sales.index') }}">All sales <x-store-icon name="arrow" /></a>
    </x-slot>
    @php
        $draft = $sale->status === 'draft';
        $completed = $sale->status === 'completed';
        $returnable = $sale->saleItems->filter(fn ($item) => $item->remainingQuantity() > 0);
    @endphp
    <div class="sale-workspace">
        <div class="sale-stack">
            <section class="panel" x-data>
                <div class="panel-title">
                    <h2 class="wrap-anywhere">{{ $sale->customer?->name ?? 'Walk-in' }}</h2>
                    <span class="badge {{ $completed ? 'good' : '' }}">{{ ucfirst($sale->status) }}</span>
                </div>
                <p class="sale-delivery muted">{{ ucfirst($sale->fulfillment) }}{{ $sale->delivery_address ? ' · '.$sale->delivery_address : '' }}</p>
                @foreach ($sale->saleItems as $item)
                    <div class="sale-line receipt-item">
                        <div>
                            <strong>{{ $item->product->name }}</strong>
                            <p class="muted">
                                {{ $item->product->sku }} · {{ $item->quantity }} × ₱{{ number_format($item->unit_price, 2) }}
                                @if ($item->line_discount > 0)
                                    · ₱{{ number_format($item->line_discount, 2) }} discount
                                @endif
                            </p>
                        </div>
                        <strong>₱{{ number_format((string) $item->lineTotal(), 2) }}</strong>
                    </div>
                @endforeach
                @if ($draft || auth()->user()->can('delete-records'))
                    <div class="actions receipt-actions">
                        @can('delete-records')
                            <button type="button" class="store-button danger mr-auto" @click="$refs.confirmDelete.showModal()">Delete sale</button>
                            <dialog x-ref="confirmDelete" class="panel confirmation" aria-labelledby="confirm-delete-title">
                                <h2 id="confirm-delete-title">Delete this sale?</h2>
                                <p>{{ $sale->sale_number }} will be removed from sales and stock calculations. Its history will be kept. This does not send a refund.</p>
                                <form action="{{ route('sales.destroy', $sale) }}" method="POST" class="actions">
                                    @csrf
                                    @method('DELETE')
                                    <button class="store-button" type="button" @click="$refs.confirmDelete.close()" autofocus>Keep sale</button>
                                    <button class="store-button danger" type="submit">Delete sale</button>
                                </form>
                            </dialog>
                        @endcan
                        @if ($draft)
                            <button type="button" class="store-button" @click="$refs.confirmCancel.showModal()">Cancel draft</button>
                            <dialog x-ref="confirmCancel" class="panel confirmation" aria-labelledby="confirm-cancel-title">
                                <h2 id="confirm-cancel-title">Cancel this draft?</h2>
                                <p>You won’t be able to edit or complete this sale. Stock will stay the same.</p>
                                <form action="{{ route('sales.cancel', $sale) }}" method="POST" class="actions">
                                    @csrf
                                    @method('PATCH')
                                    <button class="store-button" type="button" @click="$refs.confirmCancel.close()" autofocus>Keep draft</button>
                                    <button class="store-button danger" type="submit">Cancel draft</button>
                                </form>
                            </dialog>
                            <a class="store-button primary" href="{{ route('sales.edit', $sale) }}">Edit draft</a>
                        @endif
                    </div>
                @endif
            </section>

            @if ($completed)
                <section class="panel">
                    <div class="panel-title"><h2>Returns</h2></div>
                    @foreach ($sale->saleItems as $item)
                        @foreach ($item->saleReturns as $return)
                            <div class="sale-line">
                                <div class="receipt-item">
                                    <strong>{{ $item->product->name }}</strong>
                                    <strong>₱{{ number_format($return->refund_amount, 2) }}</strong>
                                </div>
                                <p class="muted">Returned {{ $return->quantity }} · Restocked {{ $return->restock_qty }} · {{ $return->refund_method === 'gcash' ? 'GCash' : ucfirst($return->refund_method) }} {{ $return->refund_ref }}</p>
                                <p>{{ $return->reason }}</p>
                                <small class="muted">{{ $return->user->name }} · {{ $return->returned_at->timezone($sale::STORE_TIMEZONE)->format('M j, Y') }}</small>
                            </div>
                        @endforeach
                    @endforeach
                    @if ($returnable->isNotEmpty())
                        <details class="return-entry" @if ($errors->any()) open @endif>
                            <summary class="inline-link"><x-store-icon name="plus" />Record return</summary>
                            <form method="POST" action="{{ route('sales.returns.store', $sale) }}" x-data="{ method: @js(old('refund_method', $sale->payments->first()?->method ?? 'cash')) }">
                                @csrf
                                @if ($errors->any())
                                    <div class="notice error" role="alert">
                                        @foreach ($errors->all() as $message)<p>{{ $message }}</p>@endforeach
                                    </div>
                                @endif
                                <div class="field-grid">
                                    <div class="col-span-full">
                                        <x-input-label for="sale_item_id" value="Product to return" />
                                        <select id="sale_item_id" name="sale_item_id" required>
                                            @foreach ($returnable as $item)
                                                <option value="{{ $item->id }}" @selected(old('sale_item_id') == $item->id)>
                                                    {{ $item->product->name }} · {{ $item->product->sku }} ({{ $item->remainingQuantity() }} returnable)
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div>
                                        <x-input-label for="quantity" value="Quantity returned" />
                                        <x-text-input type="number" id="quantity" name="quantity" min="1" step="1" :value="old('quantity', 1)" required />
                                    </div>
                                    <div>
                                        <x-input-label for="restock_qty" value="Units to restock" />
                                        <x-text-input type="number" id="restock_qty" name="restock_qty" min="0" step="1" :value="old('restock_qty', 0)" required />
                                    </div>
                                    <div>
                                        <x-input-label for="refund_method" value="Refund method" />
                                        <select id="refund_method" name="refund_method" x-model="method">
                                            <option value="cash">Cash</option>
                                            <option value="gcash">GCash</option>
                                            <option value="card">Card</option>
                                        </select>
                                    </div>
                                    <div x-cloak x-show="method !== 'cash'">
                                        <x-input-label for="refund_ref" value="Reference (optional)" />
                                        <x-text-input type="text" name="refund_ref" id="refund_ref" :value="old('refund_ref')" maxlength="255" />
                                    </div>
                                    <div class="col-span-full">
                                        <x-input-label for="reason" value="Reason for return" />
                                        <x-text-input type="text" id="reason" name="reason" :value="old('reason')" maxlength="1000" required />
                                    </div>
                                </div>
                                <div class="actions">
                                    <p class="muted mr-auto">Refunds use the original price after discounts.</p>
                                    <button class="store-button primary" type="submit">Record return</button>
                                </div>
                            </form>
                        </details>
                    @else
                        <p class="sale-line muted">All items have been returned.</p>
                    @endif
                </section>
            @endif
        </div>

        <section class="panel checkout">
            <div class="panel-title"><h2>Sale summary</h2></div>
            <div class="sale-fields">
                <dl class="sale-totals">
                    <div><dt>Sale total</dt><dd>₱{{ number_format($sale->total(), 2) }}</dd></div>
                    @if ($completed)
                        <div><dt>Refunded</dt><dd>₱{{ number_format($sale->refunded(), 2) }}</dd></div>
                        <div class="amount-due"><dt>Net sale</dt><dd>₱{{ number_format($sale->netTotal(), 2) }}</dd></div>
                    @endif
                </dl>
                @forelse ($sale->payments as $payment)
                    <div>
                        <strong>{{ $payment->method === 'gcash' ? 'GCash' : ucfirst($payment->method) }} · ₱{{ number_format($payment->amount, 2) }}</strong>
                        @if ($payment->reference_no)<p>{{ $payment->reference_no }}</p>@endif
                        <p class="muted">{{ $payment->paid_at->timezone($sale::STORE_TIMEZONE)->format('M j, Y') }} · {{ $payment->user->name }}</p>
                    </div>
                @empty
                    <p class="muted">No payments recorded.</p>
                @endforelse
            </div>
        </section>
    </div>
</x-app-layout>
