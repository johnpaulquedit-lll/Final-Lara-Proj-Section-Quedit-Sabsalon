<a class="wordmark" href="{{ auth()->check() ? route('dashboard') : route('login') }}" aria-label="{{ config('app.name') }}">
    <img src="{{ asset('stockduo.svg') }}" width="48" height="52" alt="">
    <span>Stock<span class="brand-duo">Duo</span></span>
</a>
