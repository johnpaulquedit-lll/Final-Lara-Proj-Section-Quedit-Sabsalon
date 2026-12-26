<x-app-layout>
    <x-slot name="title">{{ $product->exists ? 'Edit product' : 'Add product' }}</x-slot>
    <x-slot name="header">
        <h1>{{ $product->exists ? 'Edit product' : 'Add product' }}</h1>
    </x-slot>

    <form class="panel account-form" method="POST" action="{{ $product->exists ? route('products.update', $product) : route('products.store') }}">
        @csrf
        @if ($product->exists)
            @method('PATCH')
        @endif

        <div class="field-grid">
            <div>
                <x-input-label for="name" value="Product name" />
                <x-text-input type="text" id="name" name="name" :value="old('name', $product->name)" maxlength="255" required autofocus />
                <x-input-error :messages="$errors->get('name')" />
            </div>
            <div>
                <x-input-label for="sku" value="SKU" />
                <x-text-input type="text" id="sku" name="sku" :value="old('sku', $product->sku)" maxlength="255" placeholder="FAN-03" required />
                <x-input-error :messages="$errors->get('sku')" />
            </div>
            <div>
                <x-input-label for="category_id" value="Category" />
                <select id="category_id" name="category_id" required>
                    <option value="">Select a category</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected(old('category_id', $product->category_id) == $category->id)>{{ $category->name }}</option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('category_id')" />
            </div>
            <div>
                <x-input-label for="unit_id" value="Unit" />
                <select id="unit_id" name="unit_id" required>
                    <option value="">Select a unit</option>
                    @foreach ($units as $unit)
                        <option value="{{ $unit->id }}" @selected(old('unit_id', $product->unit_id) == $unit->id)>{{ $unit->name }} ({{ $unit->code }})</option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('unit_id')" />
            </div>
            <div>
                <x-input-label for="brand_id" value="Brand (optional)" />
                <select id="brand_id" name="brand_id">
                    <option value="">No brand</option>
                    @foreach ($brands as $brand)
                        <option value="{{ $brand->id }}" @selected(old('brand_id', $product->brand_id) == $brand->id)>{{ $brand->name }}</option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('brand_id')" />
            </div>
            <div>
                <x-input-label for="model" value="Model (optional)" />
                <x-text-input type="text" id="model" name="model" :value="old('model', $product->model)" maxlength="255" />
                <x-input-error :messages="$errors->get('model')" />
            </div>
            <div>
                <x-input-label for="selling_price" value="Selling price (₱)" />
                <x-text-input type="number" id="selling_price" name="selling_price" :value="old('selling_price', $product->selling_price)"
                              inputmode="decimal" min="0" max="9999999999.99" step="0.01" placeholder="0.00" required />
                <x-input-error :messages="$errors->get('selling_price')" />
            </div>
            <div>
                <x-input-label for="reorder_level" value="Reorder level" />
                <x-text-input type="number" id="reorder_level" name="reorder_level" :value="old('reorder_level', $product->reorder_level ?? 0)"
                              inputmode="numeric" min="0" max="4294967295" step="1" required />
                <x-input-error :messages="$errors->get('reorder_level')" />
            </div>
            <div>
                <x-input-label for="is_active" value="Status" />
                <select id="is_active" name="is_active" required>
                    <option value="1" @selected(old('is_active', $product->is_active ?? true))>Active</option>
                    <option value="0" @selected(! old('is_active', $product->is_active ?? true))>Inactive</option>
                </select>
                <x-input-error :messages="$errors->get('is_active')" />
            </div>
        </div>
        <div class="actions">
            <a class="store-button" href="{{ $product->exists ? route('products.show', $product) : route('products.index') }}">Cancel</a>
            <button type="submit" class="store-button primary">{{ $product->exists ? 'Save changes' : 'Create product' }}</button>
        </div>
    </form>
</x-app-layout>
