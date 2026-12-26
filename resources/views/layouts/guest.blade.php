<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="theme-color" content="#05070b">
        <link rel="icon" type="image/svg+xml" href="{{ asset('stockduo.svg') }}">
        <title>{{ config('app.name') }}</title>
        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="store guest font-sans antialiased">
        <main class="guest-content">
            <x-brand-logo />
            <div class="panel auth-panel">
                {{ $slot }}
            </div>
        </main>
    </body>
</html>
