<?php

namespace App\Http\Controllers;

use App\Http\Requests\UserRequest;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $search = $request->string('q')->trim()->toString();
        $users = User::query()->with('role')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->whereLike('name', "%{$search}%")->orWhereLike('email', "%{$search}%");
            })
            ->orderByDesc('is_active')->orderBy('name')->orderBy('id')
            ->paginate(10)->withQueryString();

        return view('users.index', compact('users', 'search'));
    }

    public function create(): View
    {
        $user = new User;
        $user->role_id = Role::query()->where('name', Role::STAFF)->value('id');

        return $this->form($user);
    }

    public function store(UserRequest $request): RedirectResponse
    {
        $user = new User;
        $this->saveAccount($request, $user);

        return to_route('users.show', $user)->with('success', 'Account created.');
    }

    public function show(User $user): View
    {
        return view('users.show', ['user' => $user->load('role')]);
    }

    public function edit(Request $request, User $user): View
    {
        abort_if($request->user()->is($user), 403);

        return $this->form($user);
    }

    public function update(UserRequest $request, User $user): RedirectResponse
    {
        $this->saveAccount($request, $user);

        return to_route('users.show', $user)->with('success', 'Account updated.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        abort_if($request->user()->is($user), 403);

        try {
            $user->delete();
        } catch (QueryException $exception) {
            if (! in_array((string) $exception->getCode(), ['23000', '23503'], true)) {
                throw $exception;
            }

            return to_route('users.show', $user)->withErrors([
                'account' => 'This account has transaction history. Set its status to inactive to keep those records.',
            ]);
        }

        return to_route('users.index')->with('success', 'Account deleted.');
    }

    private function form(User $user): View
    {
        return view('users.form', [
            'user' => $user,
            'roles' => Role::query()->whereIn('name', [Role::ADMIN, Role::STAFF])->orderBy('name')->get(),
        ]);
    }

    private function saveAccount(UserRequest $request, User $user): void
    {
        $user->fill($request->safe()->only(['name', 'email', 'password']));
        $user->role_id = $request->integer('role_id');
        $user->is_active = $request->boolean('is_active');

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        if (! $user->is_active) {
            $user->setRememberToken(null);
        }

        $user->save();
    }
}
