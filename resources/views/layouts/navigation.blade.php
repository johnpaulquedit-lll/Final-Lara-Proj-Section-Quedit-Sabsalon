@php
    $account = auth()->user();
    $links = [
        ['dashboard', 'dashboard', 'Dashboard', 'dashboard'],
        ['products.index', 'products', 'Products', 'products.*'],
        ['dashboard.inventory', 'inventory', 'Inventory', ['dashboard.inventory', 'inventory.*', 'adjustments.*', 'receipts.*', 'suppliers.*']],
        ['dashboard.sales', 'sales', 'Sales', ['dashboard.sales', 'sales.*']],
    ];
    if ($account->can('manage-users')) {
        $links[] = ['users.index', 'users', 'Users', 'users.*'];
    }
@endphp

<header class="mobile-bar" :inert="menuOpen">
    <button type="button" class="menu-button" x-ref="menuButton" @click="openMenu()"
            aria-label="Open navigation" aria-controls="store-sidebar" :aria-expanded="menuOpen">
        <x-store-icon name="menu" />
    </button>
    <x-brand-logo />
    <button class="sign-out" type="submit" form="sign-out-form">
        <x-store-icon name="sign-out" />Sign out
    </button>
</header>

<div class="menu-backdrop" aria-hidden="true" @click="closeMenu()"></div>
<aside id="store-sidebar" class="store-sidebar" aria-label="Store navigation">
    <div class="sidebar-brand">
        <x-brand-logo />
        <button type="button" class="menu-button" x-ref="closeButton" @click="closeMenu()" aria-label="Close navigation">
            <x-store-icon name="close" />
        </button>
    </div>

    <nav class="store-nav" aria-label="Main">
        @foreach ($links as [$route, $icon, $label, $pattern])
            <a href="{{ route($route) }}" @if (request()->routeIs($pattern)) aria-current="page" @endif>
                <x-store-icon :name="$icon" />{{ $label }}
            </a>
        @endforeach
        <a href="{{ route('profile.edit') }}" @if (request()->routeIs('profile.*')) aria-current="page" @endif>
            <x-store-icon name="profile" />Profile
        </a>
    </nav>

    <div class="sidebar-account">
        <div class="account-summary">
            <span class="avatar" aria-hidden="true">{{ Str::upper(Str::substr($account->name, 0, 1)) }}</span>
            <span class="account-name">
                <strong title="{{ $account->name }}">{{ $account->name }}</strong>
                <span>{{ $account->role->name }}</span>
            </span>
        </div>
        <form id="sign-out-form" method="POST" action="{{ route('logout') }}">
            @csrf
            <button class="sign-out" type="submit">
                <x-store-icon name="sign-out" />Sign out
            </button>
        </form>
    </div>
</aside>
