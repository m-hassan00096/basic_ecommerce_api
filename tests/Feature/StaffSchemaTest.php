<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

final class StaffSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_bootstrap_seeds_only_the_two_roles_without_users_or_grants(): void
    {
        $this->seed();
        $this->assertSame(['admin' => 'Admin', 'employee' => 'Employee'],
            Role::query()->orderBy('name')->pluck('alias_name', 'name')->all());
        $this->assertDatabaseEmpty('users');
        $this->assertDatabaseEmpty('permissions');
        $this->assertDatabaseEmpty('role_has_permissions');
    }

    public function test_reseeding_preserves_role_ids_users_and_existing_grants(): void
    {
        $this->seed(RoleSeeder::class);
        $role = Role::findByName('employee');
        $permission = Permission::create(['name' => 'test_read', 'alias_name' => 'Test read']);
        $role->givePermissionTo($permission);
        $user = User::factory()->create()->assignRole($role);
        $role->update(['alias_name' => 'Old label']);

        $this->seed(RoleSeeder::class);

        $this->assertDatabaseCount('roles', 2);
        $this->assertSame('Employee', $role->refresh()->alias_name);
        $this->assertTrue($user->fresh()->hasRole($role));
        $this->assertTrue($user->fresh()->can('test_read'));
    }

    public function test_only_one_role_can_be_attached_per_user(): void
    {
        $this->seed(RoleSeeder::class);
        $user = User::factory()->create()->assignRole('employee');
        $user->syncRoles(['admin']);
        $this->assertSame(['admin'], $user->getRoleNames()->all());

        $this->expectException(UniqueConstraintViolationException::class);
        $user->assignRole('employee');
    }

    public function test_staff_credentials_are_normalized_and_hashed(): void
    {
        $user = User::factory()->inactive()->create([
            'email' => '  Person@Example.com ', 'password' => 'Example7',
        ])->refresh();

        $this->assertSame('person@example.com', $user->email);
        $this->assertTrue(Hash::check('Example7', $user->password));
        $this->assertSame(UserStatus::Inactive, $user->status);
        $this->assertNull($user->avatar);
        $this->assertArrayNotHasKey('password', $user->toArray());

        $this->expectException(UniqueConstraintViolationException::class);
        User::factory()->create(['email' => 'PERSON@example.com']);
    }
}
