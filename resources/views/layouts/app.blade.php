<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="theme-color" content="#05070b">
        <link rel="icon" type="image/svg+xml" href="{{ asset('stockduo.svg') }}">
        <title>{{ $title ?? 'Dashboard' }} · {{ config('app.name') }}</title>
        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="store workspace font-sans antialiased"
          x-data="{
              menuOpen: false,
              openMenu() {
                  this.menuOpen = true;
                  this.$nextTick(() => this.$refs.closeButton.focus());
              },
              closeMenu() {
                  this.menuOpen = false;
                  this.$nextTick(() => this.$refs.menuButton.focus());
              }
          }"
          :class="{ 'menu-open': menuOpen }"
          @keydown.escape.window="if (menuOpen) closeMenu()"
          @resize.window="if (menuOpen && window.innerWidth > 900) menuOpen = false">
        <a class="skip-link sr-only focus:not-sr-only" href="#content" :inert="menuOpen">Skip to content</a>
        @include('layouts.navigation')
        <main class="store-main" id="content" :inert="menuOpen">
            @isset($header)
                <header class="page-heading">{{ $header }}</header>
            @endisset
            @if (session('success'))
                <div class="notice" role="status">{{ session('success') }}</div>
            @endif
            {{ $slot }}
        </main>
    </body>
</html>
