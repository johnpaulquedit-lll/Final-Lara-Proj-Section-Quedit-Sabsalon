<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    #[TestWith(['admin@example.test', Role::ADMIN])]
    #[TestWith(['staff@example.test', Role::STAFF])]
    public function test_seeded_accounts_can_log_in_and_see_their_role(string $email, string $roleName): void
    {
        $this->seed();

        $this->post(route('login'), [
            'email' => $email,
            'password' => 'InventoryDemo123!',
        ])->assertRedirectToRoute('dashboard');

        $this->assertAuthenticatedAs(User::query()->where('email', $email)->firstOrFail());
        $this->get(route('dashboard'))->assertOk()->assertSeeText($roleName);
    }

    public function test_reseeding_does_not_duplicate_accounts_or_replace_their_credentials(): void
    {
        $this->seed();

        $admin = User::query()->where('email', 'admin@example.test')->firstOrFail();
        $admin->update(['password' => 'ChangedDemoPassword123!']);
        $updatedHash = $admin->password;

        $this->seed();

        $this->assertDatabaseCount('roles', 2);
        $this->assertDatabaseCount('users', 10);
        $this->assertSame($updatedHash, $admin->fresh()->password);
    }

    public function test_guests_cannot_access_the_dashboard(): void
    {
        $this->get(route('dashboard'))->assertRedirectToRoute('login');
    }

    public function test_inactive_users_cannot_log_in(): void
    {
        $user = User::factory()->create(['is_active' => false]);

        $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_an_inactive_user_loses_access_to_an_existing_session(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('dashboard'))->assertOk();

        $user->is_active = false;
        $user->save();

        $this->get(route('dashboard'))->assertRedirectToRoute('login');

        $this->assertGuest();
    }

    public function test_only_active_admins_have_the_delete_records_permission(): void
    {
        $adminRole = Role::factory()->create(['name' => Role::ADMIN]);
        $admin = User::factory()->for($adminRole)->create();
        $staff = User::factory()->create();
        $inactiveAdmin = User::factory()->for($adminRole)->create(['is_active' => false]);

        $this->assertTrue(Gate::forUser($admin)->allows('delete-records'));
        $this->assertFalse(Gate::forUser($staff)->allows('delete-records'));
        $this->assertFalse(Gate::forUser($inactiveAdmin)->allows('delete-records'));
    }
}
