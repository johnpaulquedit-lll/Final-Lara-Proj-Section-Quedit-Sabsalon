<x-app-layout>
    <x-slot name="title">Adjust stock</x-slot>
    <x-slot name="header">
        <h1>Adjust stock</h1>
        <a class="inline-link" href="{{ route('dashboard.inventory') }}">Inventory <x-store-icon name="arrow" /></a>
    </x-slot>
    @if ($products->isEmpty())
        <p class="panel empty-state">No active products are available. <a class="inline-link" href="{{ route('products.index') }}">View products</a></p>
    @else
        @php
            $balances = $products->pluck('stock', 'product.id');
            $selected = old('product_id', request()->integer('product') ?: '');
        @endphp
        <form class="panel account-form" method="POST" action="{{ route('adjustments.store') }}"
              x-data="{
                  balances: @js($balances), product: @js($selected), direction: @js(old('direction', 'remove')),
                  quantity: @js(old('quantity', 1)), saving: false,
                  get current() { return this.balances[this.product] },
                  get after() { return this.current + (this.direction === 'add' ? 1 : -1) * Number(this.quantity) }
              }"
              @submit="if (saving) { $event.preventDefault() } else { saving = true }" @pageshow.window="saving = false">
            @csrf
            <div class="field-grid">
                <div class="col-span-full">
                    <x-input-label for="product_id" value="Product" />
                    <select id="product_id" name="product_id" x-model="product" required>
                        <option value="">Select a product</option>
                        @foreach ($products as $row)
                            <option value="{{ $row['product']->id }}" @selected($selected == $row['product']->id)>{{ $row['product']->sku }} · {{ $row['product']->name }} ({{ $row['product']->unit->code }})</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('product_id')" />
                </div>
                <div>
                    <x-input-label for="direction" value="Adjustment" />
                    <select id="direction" name="direction" x-model="direction" required>
                        <option value="remove">Remove stock</option>
                        <option value="add">Add stock</option>
                    </select>
                    <x-input-error :messages="$errors->get('direction')" />
                </div>
                <div>
                    <x-input-label for="quantity" value="Quantity" />
                    <x-text-input type="number" inputmode="numeric" name="quantity" id="quantity" x-model="quantity" min="1" max="2147483647" step="1" required />
                    <x-input-error :messages="$errors->get('quantity')" />
                </div>
                <div class="col-span-full">
                    <x-input-label for="reason" value="Reason" />
                    <textarea class="store-input mt-1.5 w-full" id="reason" name="reason" maxlength="1000" rows="2" placeholder="Damaged item, missing units or a stock count correction" required>{{ old('reason') }}</textarea>
                    <x-input-error :messages="$errors->get('reason')" />
                </div>
                <div class="col-span-full" x-cloak x-show="current !== undefined" aria-live="polite">
                    <div class="flex flex-wrap items-center gap-3 border-y border-(--line) py-4 tabular-nums">
                        <span class="muted">On hand</span><strong x-text="current"></strong>
                        <x-store-icon name="arrow" />
                        <span class="muted">After adjustment</span><strong x-text="after" :class="after < 0 ? 'text-(--danger)' : 'text-(--blue)'"></strong>
                    </div>
                    <p class="mt-2.5 text-sm text-(--warn)" x-show="after < 0">You cannot remove more units than are on hand.</p>
                </div>
            </div>
            <div class="mt-6 flex flex-wrap justify-end gap-3">
                <a class="store-button" href="{{ route('dashboard.inventory') }}">Cancel</a>
                <button class="store-button primary" type="submit" :disabled="saving || after < 0">Record adjustment</button>
            </div>
        </form>
    @endif
</x-app-layout>
