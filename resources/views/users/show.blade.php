<x-app-layout>
    <x-slot name="title">User details</x-slot>
    <x-slot name="header">
        <h1>User details</h1>
        <a class="inline-link" href="{{ route('users.index') }}">All users <x-store-icon name="arrow" /></a>
    </x-slot>
    @error('account')
        <p class="notice error" role="alert">{{ $message }}</p>
    @enderror
    <section class="panel account-form" x-data>
        <dl class="field-grid">
            <div><dt>Name</dt><dd>{{ $user->name }}</dd></div>
            <div><dt>Email</dt><dd>{{ $user->email }}</dd></div>
            <div><dt>Role</dt><dd>{{ $user->role->name }}</dd></div>
            <div><dt>Status</dt><dd>{{ $user->is_active ? 'Active' : 'Inactive' }}</dd></div>
        </dl>
        <div class="actions">
            @if ($user->is(auth()->user()))
                <a class="store-button primary" href="{{ route('profile.edit') }}">Edit my profile</a>
            @else
                @can('delete-records')
                    <button type="button" class="store-button danger mr-auto" @click="$refs.confirmDelete.showModal()">Delete user</button>
                    <dialog x-ref="confirmDelete" class="panel confirmation" aria-labelledby="confirm-title">
                        <h2 id="confirm-title">Delete this user?</h2>
                        <p>Deleting {{ $user->name }} will permanently remove their account. You can set their status to inactive instead.</p>
                        <form action="{{ route('users.destroy', $user) }}" method="POST" class="actions">
                            @csrf
                            @method('DELETE')
                            <button class="store-button" type="button" @click="$refs.confirmDelete.close()" autofocus>Cancel</button>
                            <button class="store-button danger" type="submit">Delete permanently</button>
                        </form>
                    </dialog>
                @endcan
                <a class="store-button primary" href="{{ route('users.edit', $user) }}">Edit user</a>
            @endif
        </div>
    </section>
</x-app-layout>
