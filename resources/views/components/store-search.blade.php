@props(['action', 'search', 'placeholder'])
<form action="{{ $action }}" method="get" class="filters" role="search">
    <label class="query">
        <x-store-icon name="search" />
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ $placeholder }}" aria-label="{{ $placeholder }}" />
    </label>
    {{ $slot }}
    <button class="store-button" type="submit">Search</button>
    @if (request()->filled('q') || request()->filled('status') || request()->boolean('low'))
        <a class="inline-link" href="{{ $action }}">Clear filters</a>
    @endif
</form>
