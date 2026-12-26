<x-app-layout>
    <x-slot name="title">{{ $user->exists ? 'Edit user' : 'Add user' }}</x-slot>
    <x-slot name="header">
        <h1>{{ $user->exists ? 'Edit user' : 'Add user' }}</h1>
    </x-slot>
    <form class="panel account-form" method="POST" action="{{ $user->exists ? route('users.update', $user) : route('users.store') }}">
        @csrf
        @if ($user->exists)
            @method('PATCH')
        @endif
        <div class="field-grid">
            <div>
                <x-input-label for="name" value="Name" />
                <x-text-input name="name" id="name" :value="old('name', $user->name)" maxlength="255" required autofocus />
                <x-input-error :messages="$errors->get('name')" />
            </div>
            <div>
                <x-input-label for="email" value="Email" />
                <x-text-input name="email" type="email" id="email" :value="old('email', $user->email)" maxlength="255" required />
                <x-input-error :messages="$errors->get('email')" />
            </div>
            <div>
                <x-input-label for="role_id" value="Role" />
                <select id="role_id" name="role_id" required>
                    @foreach ($roles as $role)
                        <option value="{{ $role->id }}" @selected(old('role_id', $user->role_id) == $role->id)>{{ $role->name }}</option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('role_id')" />
            </div>
            <div>
                <x-input-label for="is_active" value="Status" />
                <select id="is_active" name="is_active" required>
                    <option value="1" @selected(old('is_active', $user->is_active))>Active</option>
                    <option value="0" @selected(! old('is_active', $user->is_active))>Inactive</option>
                </select>
                <x-input-error :messages="$errors->get('is_active')" />
            </div>
            @unless ($user->exists)
                <div>
                    <x-input-label for="password" value="Password" />
                    <x-text-input name="password" type="password" id="password" autocomplete="new-password" required />
                    <x-input-error :messages="$errors->get('password')" />
                </div>
                <div>
                    <x-input-label for="password_confirmation" value="Confirm password" />
                    <x-text-input name="password_confirmation" type="password" id="password_confirmation" autocomplete="new-password" required />
                </div>
            @endunless
        </div>
        <div class="actions">
            <a class="store-button" href="{{ $user->exists ? route('users.show', $user) : route('users.index') }}">Cancel</a>
            <button type="submit" class="store-button primary">{{ $user->exists ? 'Save changes' : 'Create account' }}</button>
        </div>
    </form>
</x-app-layout>
