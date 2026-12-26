@props(['name'])
<svg {{ $attributes->class('store-icon') }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
     stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    @switch($name)
        @case('menu')
            <path d="M3 5h18M3 12h18M3 19h18"/>
            @break
        @case('close')
            <path d="M5 5l14 14M19 5 5 19"/>
            @break
        @case('sign-out')
            <path d="M10 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h5M9 12h12m-5-5 5 5-5 5"/>
            @break
        @case('profile')
            <circle cx="12" cy="8" r="4"/>
            <path d="M4 21v-1a5 5 0 0 1 5-5h6a5 5 0 0 1 5 5v1"/>
            @break
        @case('eye')
            <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/>
            <circle cx="12" cy="12" r="3"/>
            @break
        @case('eye-off')
            <path d="m3 3 18 18M9.5 5.3A10 10 0 0 1 12 5c6.5 0 10 7 10 7a19 19 0 0 1-3 4M6 6.9A20 20 0 0 0 2 12s3.5 7 10 7c1.8 0 3.4-.5 4.8-1.3M9.9 9.9a3 3 0 0 0 4.2 4.2"/>
            @break
        @case('dashboard')
            <rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/>
            <rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>
            @break
        @case('products')
            <path d="M3 4a1 1 0 0 1 1-1h8l9 9a2 2 0 0 1 0 2.8L14.8 21a2 2 0 0 1-2.8 0L3 12V4Z"/>
            <circle cx="8" cy="8" r="1.5"/>
            @break
        @case('inventory')
            <path d="m12 2 9 5v10l-9 5-9-5V7zM3 7l9 5 9-5M12 12v10M7.5 4.5l9 5v4"/>
            @break
        @case('sales')
            <path d="M5 3l3 1.5L12 3l4 1.5L19 3v18l-3-1.5-4 1.5-4-1.5L5 21zM9 9h6M9 13h4"/>
            @break
        @case('users')
            <circle cx="9" cy="8" r="3.5"/><path d="M2.5 20v-1a5 5 0 0 1 5-5h3a5 5 0 0 1 5 5v1M16 5a3.5 3.5 0 0 1 0 6.5M18 14a5 5 0 0 1 3.5 5v1"/>
            @break
        @case('money')
            <rect x="2" y="5" width="20" height="14" rx="2"/><circle cx="12" cy="12" r="3"/><path d="M6 12h.1M18 12h.1"/>
            @break
        @case('alert')
            <path d="M10.3 4a2 2 0 0 1 3.4 0l8 14A2 2 0 0 1 20 21H4a2 2 0 0 1-1.7-3zM12 10v4M12 17h.01"/>
            @break
        @case('calendar')
            <rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4M16 3v4M3 10h18M8 14h1m3 0h1m3 0h.1M8 17h1m3 0h1"/>
            @break
        @case('down')
            <path d="m6 9 6 6 6-6"/>
            @break
        @case('arrow')
            <path d="M4 12h16m-6-6 6 6-6 6"/>
            @break
        @case('plus')
            <path d="M5 12h14M12 5v14"/>
            @break
        @case('search')
            <circle cx="10.5" cy="10.5" r="7"/><path d="m16 16 5 5"/>
            @break
    @endswitch
</svg>
