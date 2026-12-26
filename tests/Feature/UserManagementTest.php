<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->for(Role::factory()->state(['name' => Role::ADMIN]))->create();
    }

    public function test_guest_is_redirected_to_login_for_user_management(): void
    {
        $this->get(route('users.index'))->assertRedirectToRoute('login');
    }

    #[TestWith(['GET', 'users.index'])]
    #[TestWith(['GET', 'users.create'])]
    #[TestWith(['POST', 'users.store'])]
    #[TestWith(['GET', 'users.show'])]
    #[TestWith(['GET', 'users.edit'])]
    #[TestWith(['PATCH', 'users.update'])]
    #[TestWith(['DELETE', 'users.destroy'])]
    public function test_staff_cannot_access_admin_routes(string $method, string $route): void
    {
        $staff = User::factory()->create();
        $target = $this->admin();
        $url = route($route, in_array($route, ['users.index', 'users.create', 'users.store'], true) ? [] : [$target]);

        $this->actingAs($staff)->call($method, $url)->assertForbidden();

        $this->assertModelExists($target);
    }

    public function test_admin_can_create_a_staff_account_and_view_its_role(): void
    {
        $this->actingAs($this->admin());
        $role = Role::query()->where('name', Role::STAFF)->sole();
        $this->get(route('users.create'))->assertOk()->assertSeeText('Confirm password');

        $response = $this->post(route('users.store'), [
            'name' => 'Store Cashier',
            'email' => 'cashier@example.test',
            'role_id' => $role->id,
            'is_active' => '1',
            'password' => 'CashierDemo123!',
            'password_confirmation' => 'CashierDemo123!',
        ]);

        $user = User::query()->where('email', 'cashier@example.test')->sole();
        $response->assertRedirectToRoute('users.show', $user)->assertSessionHas('success');
        $this->assertTrue(Hash::check('CashierDemo123!', $user->password));
        $this->assertTrue($user->is_active);
        $this->assertTrue($user->role->is($role));
        $this->get(route('users.show', $user))->assertOk()->assertSeeText('Store Cashier')->assertSeeText('Staff');
    }

    public function test_admin_cannot_create_an_invalid_account(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('users.store'), [
            'email' => $admin->email, 'role_id' => 99999, 'is_active' => 'maybe',
            'password' => 'password', 'password_confirmation' => 'different',
        ])->assertSessionHasErrors(['name', 'email', 'role_id', 'is_active', 'password']);

        $this->assertDatabaseCount('users', 1);
    }

    public function test_admin_can_edit_access_without_changing_the_accounts_password(): void
    {
        $admin = $this->admin();
        $target = User::factory()->create();
        $this->actingAs($admin)->get(route('users.edit', $target))->assertOk();

        $this->patch(route('users.update', $target), [
            'name' => 'Updated Name', 'email' => 'updated@example.test',
            'role_id' => $admin->role_id, 'is_active' => '0', 'password' => 'unexpected',
        ])->assertRedirectToRoute('users.show', $target)->assertSessionHas('success');

        $changed = $target->fresh();
        $this->assertSame('Updated Name', $changed->name);
        $this->assertNull($changed->email_verified_at);
        $this->assertSame($admin->role_id, $changed->role_id);
        $this->assertFalse($changed->is_active);
        $this->assertNull($changed->remember_token);
        $this->assertSame($target->password, $changed->password);
    }

    public function test_admin_cannot_disable_demote_or_delete_their_own_account(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        $this->get(route('users.edit', $admin))->assertForbidden();
        $this->patch(route('users.update', $admin), ['is_active' => 0])->assertForbidden();
        $this->delete(route('users.destroy', $admin))->assertForbidden();

        $this->assertTrue($admin->fresh()->is_active);
        $this->assertSame(Role::ADMIN, $admin->fresh()->role->name);
    }

    public function test_admin_can_delete_an_unreferenced_user(): void
    {
        $target = User::factory()->create();

        $this->actingAs($this->admin())->delete(route('users.destroy', $target))
            ->assertRedirectToRoute('users.index')->assertSessionHas('success');

        $this->assertModelMissing($target);
    }

    public function test_users_with_transaction_history_are_preserved(): void
    {
        $this->seed();
        $admin = User::query()->where('email', 'admin@example.test')->sole();
        $cashier = User::query()->where('email', 'staff@example.test')->sole();

        $this->actingAs($admin)->delete(route('users.destroy', $cashier))
            ->assertRedirectToRoute('users.show', $cashier)->assertSessionHasErrors('account');

        $this->assertModelExists($cashier);
    }

    public function test_admin_can_search_accounts_by_email_and_names_are_escaped(): void
    {
        $admin = $this->admin();
        User::factory()->create(['name' => '<b>Cashier</b>', 'email' => 'cashier@example.test']);
        User::factory()->create(['name' => 'Other employee']);

        $this->actingAs($admin)->get(route('users.index', ['q' => 'cashier@example.test']))
            ->assertOk()->assertSeeText('<b>Cashier</b>')->assertDontSee('<b>Cashier</b>', false)
            ->assertDontSeeText('Other employee');
    }
}
