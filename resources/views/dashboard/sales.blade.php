<x-app-layout>
    <x-slot name="title">Sales</x-slot>
    <x-slot name="header">
        <div><h1>Sales</h1><p>View receipts, manage drafts and record returns.</p></div>
        @if ($salesReady)
            <a class="store-button primary" href="{{ route('sales.create') }}"><x-store-icon name="plus" />New sale</a>
        @endif
    </x-slot>
    <section class="panel">
        <x-store-search :action="route('sales.index')" :search="$search" placeholder="Sale number or customer">
            <select name="status" aria-label="Sale status">
                <option value="">All statuses</option>
                @foreach (['completed', 'draft', 'cancelled'] as $option)
                    <option value="{{ $option }}" @selected($status === $option)>{{ ucfirst($option) }}</option>
                @endforeach
            </select>
        </x-store-search>
        <x-sale-list :sales="$sales" :ready="$salesReady" />
        @if ($sales?->hasPages())
            <div class="pagination">{{ $sales->links() }}</div>
        @endif
    </section>
</x-app-layout>
