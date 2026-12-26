<x-app-layout>
    <x-slot name="title">Users</x-slot>
    <x-slot name="header">
        <div>
            <h1>Users</h1>
            <p>Manage account roles and access to the store.</p>
        </div>
        <a class="store-button primary" href="{{ route('users.create') }}"><x-store-icon name="plus" />Add user</a>
    </x-slot>
    <section class="panel">
        <x-store-search :action="route('users.index')" :search="$search" placeholder="Search by name or email" />
        @if ($users->isEmpty())
            <p class="empty-state">No users match this search.</p>
        @else
            <div class="table-wrap">
                <table class="store-table">
                    <thead><tr><th>User</th><th>Role</th><th>Status</th><th><span class="sr-only">View account</span></th></tr></thead>
                    <tbody>
                        @foreach ($users as $user)
                            <tr>
                                <td>
                                    <a class="font-semibold hover:underline" href="{{ route('users.show', $user) }}">{{ $user->name }}</a>
                                    @if ($user->is(auth()->user())) <span class="muted">(you)</span> @endif
                                    <small>{{ $user->email }}</small>
                                </td>
                                <td>{{ $user->role->name }}</td>
                                <td><span class="badge {{ $user->is_active ? 'good' : '' }}">{{ $user->is_active ? 'Active' : 'Inactive' }}</span></td>
                                <td class="text-right">
                                    <a class="inline-link" href="{{ route('users.show', $user) }}" aria-label="View {{ $user->name }}">
                                        <span class="narrow-hide">View</span><x-store-icon name="arrow" />
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($users->hasPages())
                <div class="pagination">{{ $users->links() }}</div>
            @endif
        @endif
    </section>
</x-app-layout>
