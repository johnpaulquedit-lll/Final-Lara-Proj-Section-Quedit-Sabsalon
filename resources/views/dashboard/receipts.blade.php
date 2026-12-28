<x-app-layout>
    <x-slot name="title">Receipts</x-slot>
    <x-slot name="header">
        <div>
            <h1>Receipts</h1>
            <p id="result-count" role="status">{{ $receipts->total() }} {{ Str::plural('delivery', $receipts->total()) }} {{ $search !== '' || $status !== '' ? 'found' : 'on file' }}</p>
        </div>
        <a class="store-button primary" href="{{ route('receipts.create') }}"><x-store-icon name="plus" />Receive stock</a>
    </x-slot>
    <x-inventory-nav />
    <section class="panel">
        <x-store-search :action="route('receipts.index')" :search="$search" placeholder="Reference or supplier" :live="true">
            <select name="status" aria-label="Receipt status">
                <option value="">All statuses</option>
                <option value="draft" @selected($status === 'draft')>Draft</option>
                <option value="posted" @selected($status === 'posted')>Posted</option>
            </select>
        </x-store-search>
        <div id="search-results">
            @if ($receipts->isEmpty())
                <p class="empty-state">{{ $search === '' && $status === '' ? 'No deliveries yet. Receive stock to add your first receipt.' : 'No receipts match these filters.' }}</p>
            @else
                <div class="table-wrap">
                    <table class="store-table">
                        <thead><tr><th>Reference</th><th class="narrow-hide">Received</th><th class="narrow-hide">Products</th><th>Status</th><th><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach ($receipts as $receipt)
                                <tr>
                                    <td>
                                        <a class="font-semibold" href="{{ route('receipts.show', $receipt) }}">{{ $receipt->supplier_ref }}</a>
                                        <small>{{ $receipt->supplier->name }}</small>
                                    </td>
                                    <td class="narrow-hide">{{ $receipt->received_at->timezone(\App\Models\Sale::STORE_TIMEZONE)->format('M j, Y') }}</td>
                                    <td class="narrow-hide">{{ $receipt->receipt_items_count }}</td>
                                    <td><span class="badge {{ $receipt->status === $receipt::POSTED ? 'good' : 'warning' }}">{{ ucfirst($receipt->status) }}</span></td>
                                    <td class="text-right">
                                        <a class="inline-link" href="{{ route('receipts.show', $receipt) }}" aria-label="View {{ $receipt->supplier_ref }}">View <x-store-icon name="arrow" /></a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($receipts->hasPages())
                    <div class="pagination">{{ $receipts->links() }}</div>
                @endif
            @endif
        </div>
    </section>
</x-app-layout>
