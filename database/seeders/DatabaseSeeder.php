<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(RoleSeeder::class);

        if (! app()->environment('local', 'testing')) {
            return;
        }

        $roles = Role::query()->whereIn('name', [Role::ADMIN, Role::STAFF])->pluck('id', 'name');

        User::query()->firstOrCreate(
            ['email' => 'admin@example.test'],
            ['name' => 'Demo Admin', 'role_id' => $roles[Role::ADMIN], 'password' => 'InventoryDemo123!'],
        );

        User::query()->firstOrCreate(
            ['email' => 'staff@example.test'],
            ['name' => 'Demo Staff', 'role_id' => $roles[Role::STAFF], 'password' => 'InventoryDemo123!'],
        );

        foreach (range(1, 8) as $number) {
            User::query()->firstOrCreate(
                ['email' => "staff-sample-{$number}@example.test"],
                [
                    'name' => "Sample Staff {$number}",
                    'role_id' => $roles[Role::STAFF],
                    'password' => Str::password(),
                    'is_active' => false,
                ],
            );
        }

        $this->call(InventorySeeder::class);
        $this->call(SalesSeeder::class);
    }
}
