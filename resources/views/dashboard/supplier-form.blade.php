<x-app-layout>
    <x-slot name="title">{{ $supplier->exists ? 'Edit supplier' : 'Add supplier' }}</x-slot>
    <x-slot name="header">
        <h1>{{ $supplier->exists ? 'Edit supplier' : 'Add supplier' }}</h1>
        <a class="inline-link" href="{{ route('suppliers.index') }}">Suppliers <x-store-icon name="arrow" /></a>
    </x-slot>
    @error('supplier')
        <p role="alert" class="notice error">{{ $message }}</p>
    @enderror
    <section class="panel account-form" x-data>
        <form method="POST" action="{{ $supplier->exists ? route('suppliers.update', $supplier) : route('suppliers.store') }}">
            @csrf
            @if ($supplier->exists)
                @method('PATCH')
            @endif
            <div class="field-grid">
                <div>
                    <x-input-label for="name" value="Supplier name" />
                    <x-text-input type="text" id="name" name="name" :value="old('name', $supplier->name)" maxlength="255" required autofocus />
                    <x-input-error :messages="$errors->get('name')" />
                </div>
                <div>
                    <x-input-label for="contact_person" value="Contact person (optional)" />
                    <x-text-input type="text" id="contact_person" name="contact_person" :value="old('contact_person', $supplier->contact_person)" maxlength="255" />
                    <x-input-error :messages="$errors->get('contact_person')" />
                </div>
                <div>
                    <x-input-label for="phone" value="Phone (optional)" />
                    <x-text-input id="phone" name="phone" type="tel" :value="old('phone', $supplier->phone)" maxlength="50" />
                    <x-input-error :messages="$errors->get('phone')" />
                </div>
                <div>
                    <x-input-label for="email" value="Email (optional)" />
                    <x-text-input id="email" name="email" type="email" :value="old('email', $supplier->email)" maxlength="255" />
                    <x-input-error :messages="$errors->get('email')" />
                </div>
                <div class="col-span-full">
                    <x-input-label for="address" value="Address (optional)" />
                    <textarea id="address" name="address" class="store-input mt-1.5 w-full" rows="2" maxlength="1000">{{ old('address', $supplier->address) }}</textarea>
                    <x-input-error :messages="$errors->get('address')" />
                </div>
            </div>
            <div class="actions">
                @if ($supplier->exists && auth()->user()->can('delete-records'))
                    <button type="button" class="store-button danger mr-auto" @click="$refs.confirmDelete.showModal()">Delete supplier</button>
                @endif
                <a class="store-button" href="{{ route('suppliers.index') }}">Cancel</a>
                <button type="submit" class="store-button primary">{{ $supplier->exists ? 'Save changes' : 'Add supplier' }}</button>
            </div>
        </form>
        @if ($supplier->exists && auth()->user()->can('delete-records'))
            <dialog x-ref="confirmDelete" class="panel confirmation" aria-labelledby="delete-title">
                <h2 id="delete-title">Delete supplier?</h2>
                <p>This permanently removes {{ $supplier->name }}. Suppliers with receipts must stay on file.</p>
                <form class="actions" method="POST" action="{{ route('suppliers.destroy', $supplier) }}">
                    @csrf
                    @method('DELETE')
                    <button class="store-button" type="button" @click="$refs.confirmDelete.close()" autofocus>Cancel</button>
                    <button class="store-button danger" type="submit">Delete supplier</button>
                </form>
            </dialog>
        @endif
    </section>
</x-app-layout>
