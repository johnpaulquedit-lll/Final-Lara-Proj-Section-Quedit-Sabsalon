<x-app-layout>
    <x-slot name="title">Profile</x-slot>
    <x-slot name="header">
        <h1>{{ __('Profile') }}</h1>
    </x-slot>

    <div class="overview-grid items-start">
        <div class="panel p-5 sm:p-7">
            @include('profile.partials.update-profile-information-form')
        </div>
        <div class="panel p-5 sm:p-7">
            @include('profile.partials.update-password-form')
        </div>
    </div>
</x-app-layout>
