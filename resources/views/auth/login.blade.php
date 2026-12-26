<x-guest-layout>
    <h1>{{ __('Log in') }}</h1>

    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form method="POST" action="{{ route('login') }}">
        @csrf
        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input id="email" class="mt-2 block w-full" type="email" name="email" :value="old('email')"
                          placeholder="you@example.com" required autofocus autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div class="mt-5">
            <x-input-label for="password" :value="__('Password')" />
            <div class="password-field mt-2" x-data="{ visible: false }">
                <x-text-input id="password" class="block w-full" type="password" x-bind:type="visible ? 'text' : 'password'"
                              name="password" placeholder="Enter your password" required autocomplete="current-password" />
                <button type="button" class="password-toggle" x-cloak
                        aria-controls="password" :aria-label="visible ? 'Hide password' : 'Show password'"
                        :title="visible ? 'Hide password' : 'Show password'" @click="visible = !visible">
                    <span x-show="!visible"><x-store-icon name="eye-off" /></span>
                    <span x-show="visible"><x-store-icon name="eye" /></span>
                </button>
            </div>
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <div class="login-options">
            <label for="remember_me" class="flex items-center gap-2">
                <input id="remember_me" type="checkbox" name="remember">
                {{ __('Remember me') }}
            </label>
            @if (Route::has('password.request'))
                <a href="{{ route('password.request') }}">{{ __('Forgot your password?') }}</a>
            @endif
        </div>

        <x-primary-button class="w-full">
            {{ __('Log in') }} <x-store-icon name="arrow" />
        </x-primary-button>
    </form>

    <p class="auth-alternate">
        {{ __('New to :store?', ['store' => config('app.name')]) }} <a href="{{ route('register') }}">{{ __('Create an account') }}</a>
    </p>
</x-guest-layout>
