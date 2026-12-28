<x-app-layout>
    <x-slot name="title">{{ $receipt->exists ? 'Edit draft' : 'Receive stock' }}</x-slot>
    <x-slot name="header">
        <h1>{{ $receipt->exists ? 'Edit draft' : 'Receive stock' }}</h1>
        <a class="inline-link shrink-0" href="{{ route('receipts.index') }}">All receipts <x-store-icon name="arrow" /></a>
    </x-slot>
    @if ($errors->any())
        <div class="notice error" role="alert">
            @foreach ($errors->all() as $message)<p>{{ $message }}</p>@endforeach
        </div>
    @endif
    @if ($suppliers->isEmpty())
        <p class="panel empty-state">This delivery needs a supplier. <a class="inline-link" href="{{ route('suppliers.create') }}">Add supplier</a></p>
    @elseif ($products->isEmpty())
        <p class="panel empty-state">No active products are available. <a class="inline-link" href="{{ route('products.index') }}">View products</a></p>
    @else
        @php
            $initialItems = collect(old('items', $items->toArray()))->filter(fn ($item) => is_array($item))->values()->take(100);
            $minimumItems = auth()->user()->can('delete-records') ? 1 : max(1, $items->count());
            if ($initialItems->isEmpty()) {
                $initialItems->push(['product_id' => '', 'quantity' => 1, 'unit_cost' => '']);
            }
        @endphp
        <form method="POST" action="{{ $receipt->exists ? route('receipts.update', $receipt) : route('receipts.store') }}" class="sale-workspace"
              x-data="{
                  items: @js($initialItems).map((item, key) => ({ ...item, key })),
                  nextKey: {{ $initialItems->count() }},
                  addItem() {
                      this.items.push({ key: this.nextKey++, product_id: '', quantity: 1, unit_cost: '' });
                      this.$nextTick(() => document.getElementById('product-' + (this.items.length - 1)).focus());
                  },
                  get total() {
                      const cents = this.items.reduce((sum, item) => sum + Math.round(Number(item.unit_cost) * 100) * Number(item.quantity), 0);
                      return (cents / 100).toLocaleString('en-PH', {style: 'currency', currency: 'PHP'});
                  }
              }">
            @csrf
            @if ($receipt->exists)
                @method('PATCH')
            @endif
            <div class="sale-stack">
                <section class="panel">
                    <div class="panel-title">
                        <h2>Delivery</h2>
                        <a class="inline-link" href="{{ route('suppliers.create') }}"><x-store-icon name="plus" />Add supplier</a>
                    </div>
                    <div class="field-grid sale-fields">
                        <div>
                            <x-input-label for="supplier_id" value="Supplier" />
                            <select id="supplier_id" name="supplier_id" required>
                                <option value="">Select a supplier</option>
                                @foreach ($suppliers as $supplier)
                                    <option value="{{ $supplier->id }}" @selected(old('supplier_id', $receipt->supplier_id ?? request()->integer('supplier')) == $supplier->id)>{{ $supplier->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <x-input-label for="supplier_ref" value="Supplier reference" />
                            <x-text-input id="supplier_ref" type="text" name="supplier_ref" :value="old('supplier_ref', $receipt->supplier_ref)" maxlength="255" placeholder="Delivery or invoice number" required />
                        </div>
                    </div>
                </section>
                <section class="panel">
                    <div class="panel-title">
                        <h2>Products</h2>
                        <button type="button" class="inline-link" @click="addItem()" :disabled="items.length >= 100">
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
                                            <option value="{{ $product->id }}">{{ $product->sku }} · {{ $product->name }} ({{ $product->unit->code }})</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="muted" :for="'quantity-' + index">Quantity</label>
                                    <input class="store-input" type="number" :id="'quantity-' + index" :name="'items[' + index + '][quantity]'"
                                           x-model="item.quantity" inputmode="numeric" min="1" max="4294967295" step="1" required>
                                </div>
                                <div>
                                    <label class="muted" :for="'cost-' + index">Unit cost (₱)</label>
                                    <input class="store-input" type="number" :id="'cost-' + index" :name="'items[' + index + '][unit_cost]'"
                                           x-model="item.unit_cost" inputmode="decimal" min="0" max="9999999999.99" step="0.01" placeholder="0.00" required>
                                </div>
                            </div>
                            <div class="mt-3 text-right" x-cloak x-show="items.length > {{ $minimumItems }}">
                                <button type="button" class="inline-link" @click="items.splice(index, 1)" :aria-label="'Remove item ' + (index + 1)">Remove item</button>
                            </div>
                        </div>
                    </template>
                </section>
            </div>
            <section class="panel">
                <div class="panel-title"><h2>Receipt summary</h2></div>
                <div class="sale-stack sale-fields">
                    <dl class="sale-totals" aria-live="polite">
                        <div><dt>Items</dt><dd x-text="items.length"></dd></div>
                        <div class="amount-due"><dt>Total cost</dt><dd x-text="total"></dd></div>
                    </dl>
                    <p class="muted">Posting adds stock immediately. Save a draft to review this delivery before posting.</p>
                    <div class="checkout-actions">
                        <button class="store-button primary" type="submit" name="status" value="posted">Post receipt</button>
                        <button class="store-button" type="submit" name="status" value="draft">Save draft</button>
                    </div>
                </div>
            </section>
        </form>
    @endif
</x-app-layout>
