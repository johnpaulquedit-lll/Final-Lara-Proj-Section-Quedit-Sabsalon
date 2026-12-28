<x-app-layout>
    <x-slot name="title">{{ $sale->exists ? 'Edit draft' : 'New sale' }}</x-slot>
    <x-slot name="header">
        <div>
            <h1>{{ $sale->exists ? 'Edit draft' : 'New sale' }}</h1>
            @if ($sale->exists)<p>{{ $sale->sale_number }}</p>@endif
        </div>
        <a class="inline-link" href="{{ route('sales.index') }}">All sales <x-store-icon name="arrow" /></a>
    </x-slot>

    @if ($errors->any())
        <div class="notice error" role="alert">
            @foreach ($errors->all() as $message)<p>{{ $message }}</p>@endforeach
        </div>
    @endif

    @if ($products->isEmpty())
        <p class="panel empty-state">No active products are available. <a class="inline-link" href="{{ route('products.index') }}">View products</a></p>
    @else
        @php($initialItems = old('items', $items))
        @php($minimumItems = auth()->user()->can('delete-records') ? 1 : max(1, $items->count()))
        <form class="sale-workspace" method="POST"
              x-data="saleForm(@js($products), @js($initialItems), @js(old('payment_method', 'cash')), @js(old('cash_received') ?? ''))"
              @submit="if (submitting) { $event.preventDefault() } else { submitting = true }" @pageshow.window="submitting = false"
              action="{{ $sale->exists ? route('sales.update', $sale) : route('sales.store') }}">
            @csrf
            <input type="hidden" name="quoted_total" :value="(total / 100).toFixed(2)">
            @if ($sale->exists)
                @method('PATCH')
            @endif
            <div class="sale-stack">
                <section class="panel">
                    <div class="panel-title"><h2>Customer &amp; fulfillment</h2></div>
                    <div class="field-grid sale-fields" x-data="{ customer: @js(old('customer_id', $sale->customer_id ?? '')), fulfillment: @js(old('fulfillment', $sale->fulfillment ?? 'pickup')) }">
                        <div>
                            <x-input-label for="customer_id" value="Customer" />
                            <select name="customer_id" id="customer_id" x-model="customer">
                                <option value="">Walk-in</option>
                                <option value="new">Add new customer</option>
                                @foreach ($customers as $customer)
                                    <option value="{{ $customer->id }}">{{ $customer->name }}{{ $customer->phone ? ' · '.$customer->phone : '' }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <x-input-label for="fulfillment" value="Fulfillment" />
                            <select name="fulfillment" id="fulfillment" x-model="fulfillment" required>
                                <option value="pickup">Pickup</option>
                                <option value="delivery">Delivery</option>
                            </select>
                        </div>
                        <div x-cloak x-show="customer === 'new'">
                            <x-input-label for="customer_name" value="New customer name" />
                            <input class="store-input" type="text" id="customer_name" name="customer_name" value="{{ old('customer_name') }}"
                                   :required="customer === 'new'" :disabled="customer !== 'new'" maxlength="255">
                        </div>
                        <div x-cloak x-show="fulfillment === 'delivery'" class="col-span-full">
                            <x-input-label for="delivery_address" value="Delivery address" />
                            <input class="store-input" type="text" id="delivery_address" name="delivery_address"
                                   value="{{ old('delivery_address', $sale->delivery_address) }}" maxlength="1000"
                                   :required="fulfillment === 'delivery'" :disabled="fulfillment !== 'delivery'">
                        </div>
                    </div>
                </section>
                <section class="panel">
                    <div class="panel-title">
                        <h2>Sale items</h2>
                        <button type="button" class="inline-link" @click="addItem(); $nextTick(() => document.getElementById('product-' + (items.length - 1)).focus())">
                            <x-store-icon name="plus" />Add item
                        </button>
                    </div>
                    <template x-for="(item, index) in items" :key="item.key">
                        <div class="sale-line">
                            <div class="field-grid sale-item-fields">
                                <div class="sale-product">
                                    <label class="muted" :for="'product-' + index" x-text="'Product ' + (index + 1)"></label>
                                    <select :id="'product-' + index" :name="'items[' + index + '][product_id]'" x-model="item.product_id" required>
                                        <option value="">Select a product</option>
                                        @foreach ($products as $product)
                                            <option value="{{ $product['id'] }}">{{ $product['label'] }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="muted" :for="'quantity-' + index">Quantity</label>
                                    <input class="store-input" type="number" min="1" step="1" max="4294967295" required inputmode="numeric"
                                           :id="'quantity-' + index" :name="'items[' + index + '][quantity]'" x-model="item.quantity">
                                </div>
                                <div>
                                    <label class="muted" :for="'discount-' + index">Discount (₱)</label>
                                    <input class="store-input" type="number" min="0" step="0.01" placeholder="0.00" inputmode="decimal"
                                           :id="'discount-' + index" :name="'items[' + index + '][line_discount]'" x-model="item.line_discount">
                                </div>
                            </div>
                            <div class="line-summary">
                                <span class="muted" x-show="products[item.product_id]"
                                      x-text="products[item.product_id] ? money(cents(products[item.product_id].price)) + ' each · ' + products[item.product_id].available + ' ' + products[item.product_id].unit + ' available' : ''"></span>
                                <button type="button" class="inline-link" x-show="items.length > {{ $minimumItems }}" @click="items.splice(index, 1)"
                                        :aria-label="'Remove item ' + (index + 1)">Remove</button>
                                <strong x-text="itemError(item) ? '—' : money(gross(item) - cents(item.line_discount))"></strong>
                            </div>
                            <p class="sale-warning" role="status" x-show="itemError(item)" x-text="itemError(item)"></p>
                            <p class="sale-warning" role="status" x-show="!itemError(item) && exceedsStock(item)">
                                Not enough stock. Reduce the quantity or save a draft.
                            </p>
                        </div>
                    </template>
                    <noscript><p class="notice error">Enable JavaScript to enter sale items and calculate totals.</p></noscript>
                </section>
            </div>

            <section class="panel checkout">
                <div class="panel-title"><h2>Checkout</h2></div>
                <div class="sale-fields">
                    <dl class="sale-totals" aria-live="polite">
                        <div><dt>Subtotal</dt><dd x-text="money(subtotal)"></dd></div>
                        <div><dt>Discount</dt><dd x-text="money(discount)"></dd></div>
                        <div class="amount-due"><dt>Total</dt><dd x-text="invalidItems ? '—' : money(total)"></dd></div>
                    </dl>
                    <p class="sale-warning" role="status" x-cloak x-show="total > 999999999999">The total exceeds ₱9,999,999,999.99.</p>
                    <div class="field-grid">
                        <div>
                            <x-input-label for="payment_method" value="Payment method" />
                            <select name="payment_method" id="payment_method" x-model="paymentMethod">
                                <option value="cash">Cash</option>
                                <option value="gcash">GCash</option>
                                <option value="card">Card</option>
                            </select>
                        </div>
                        <div x-cloak x-show="paymentMethod === 'cash'">
                            <x-input-label for="cash_received" value="Cash received (₱)" />
                            <input class="store-input" type="text" inputmode="decimal" name="cash_received" id="cash_received"
                                   autocomplete="off" placeholder="Leave blank for exact cash" x-model="cashReceived"
                                   :disabled="paymentMethod !== 'cash'" :aria-invalid="invalidCash || changeDue < 0" aria-describedby="cash-feedback">
                            <div id="cash-feedback" aria-live="polite">
                                <p class="sale-warning" x-show="invalidCash">Enter a cash amount with up to two decimal places.</p>
                                <div class="cash-balance" :class="{ 'short': changeDue < 0 }" x-show="!invalidCash && !invalidItems">
                                    <span x-text="changeDue < 0 ? 'Still due' : 'Change due'"></span>
                                    <strong x-text="money(Math.abs(changeDue))"></strong>
                                </div>
                            </div>
                        </div>
                        <div x-cloak x-show="paymentMethod !== 'cash'">
                            <x-input-label for="reference_no" value="Payment reference (optional)" />
                            <x-text-input type="text" id="reference_no" name="reference_no" :value="old('reference_no')" maxlength="255"
                                          x-bind:disabled="paymentMethod === 'cash'" />
                        </div>
                    </div>
                    <div class="checkout-actions">
                        <button class="store-button primary" type="submit" name="status" value="completed"
                                :disabled="invalidItems || shortStock || invalidCash || changeDue < 0">Complete sale</button>
                        <button class="store-button" type="submit" name="status" value="draft" :disabled="invalidItems">Save draft</button>
                    </div>
                    <p class="muted">Complete the sale after receiving payment. Drafts leave stock unchanged.</p>
                </div>
            </section>
        </form>
    @endif
</x-app-layout>
