<x-app-layout>
    <x-slot name="title">Suppliers</x-slot>
    <x-slot name="header">
        <div>
            <h1>Suppliers</h1>
            <p>{{ $suppliers->total() }} {{ Str::plural('supplier', $suppliers->total()) }} {{ $search === '' ? 'on file' : 'found' }}</p>
        </div>
        <a class="store-button primary" href="{{ route('suppliers.create') }}"><x-store-icon name="plus" />Add supplier</a>
    </x-slot>
    <x-inventory-nav />
    <section class="panel">
        <x-store-search :action="route('suppliers.index')" :search="$search" placeholder="Name, email or phone" />
        @if ($suppliers->isEmpty())
            <p class="empty-state">{{ $search === '' ? 'Add your first supplier to receive a delivery.' : 'No suppliers match this search.' }}</p>
        @else
            <div class="table-wrap">
                <table class="store-table">
                    <thead><tr><th>Supplier</th><th class="narrow-hide">Contact</th><th>Receipts</th><th><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                        @foreach ($suppliers as $supplier)
                            <tr>
                                <td>
                                    <a class="font-semibold" href="{{ route('suppliers.edit', $supplier) }}">{{ $supplier->name }}</a>
                                    <small>{{ $supplier->contact_person }}</small>
                                </td>
                                <td class="narrow-hide wrap-anywhere">{{ $supplier->phone ?? '—' }}<small>{{ $supplier->email }}</small></td>
                                <td>{{ $supplier->goods_receipts_count }}</td>
                                <td>
                                    <div class="flex flex-wrap justify-end gap-x-5 gap-y-2">
                                        <a class="inline-link" href="{{ route('suppliers.edit', $supplier) }}" aria-label="Edit {{ $supplier->name }}">Edit</a>
                                        <a class="inline-link" href="{{ route('receipts.create', ['supplier' => $supplier->id]) }}" aria-label="Receive stock from {{ $supplier->name }}">Receive <x-store-icon name="arrow" /></a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($suppliers->hasPages())
                <div class="pagination">{{ $suppliers->links() }}</div>
            @endif
        @endif
    </section>
</x-app-layout>
