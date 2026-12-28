<nav class="mb-5 flex flex-wrap gap-x-5 border-b border-(--line) text-sm font-semibold sm:gap-x-7" aria-label="Inventory">
    @foreach (['dashboard.inventory' => 'Stock levels', 'receipts.index' => 'Receipts', 'suppliers.index' => 'Suppliers', 'inventory.history' => 'History'] as $route => $label)
        <a href="{{ route($route) }}" @if (request()->routeIs($route)) aria-current="page" @endif
           class="border-b-2 border-transparent py-3 text-(--muted) hover:text-(--ink) aria-[current=page]:border-(--bar) aria-[current=page]:text-(--blue)">{{ $label }}</a>
    @endforeach
</nav>
