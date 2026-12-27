@props(['action', 'search', 'placeholder', 'live' => false])
@php($filtered = request()->filled('q') || request()->filled('status') || request()->boolean('low'))
<form action="{{ $action }}" method="get" class="filters" role="search"
      @if ($live) data-live-search aria-controls="search-results" @endif>
    <label class="query">
        <x-store-icon name="search" />
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ $placeholder }}" aria-label="{{ $placeholder }}" />
    </label>
    {{ $slot }}
    <button class="store-button" type="submit" aria-label="Search">
        @if ($live)
            <x-store-icon name="search" />
        @endif
        <span>Search</span>
    </button>
    @if ($live || $filtered)
        <a class="inline-link" href="{{ $action }}" aria-label="Clear filters" @if (! $filtered) hidden @endif>
            <span>Clear<span @class(['narrow-hide' => $live])> filters</span></span>
        </a>
    @endif
    @if ($live)
        <p class="search-error" role="alert" hidden>Results couldn’t update. Press Search to try again.</p>
    @endif
</form>
