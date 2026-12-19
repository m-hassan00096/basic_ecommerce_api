<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

abstract class UserManagementTestCase extends TestCase
{
    use RefreshDatabase;

    protected const USERS = '/api/admin/users';

    protected User $operator;

    protected Role $admin;

    protected Role $employee;

    protected function setUp(): void
    {
        parent::setUp();
        config(['sanctum.stateful' => ['localhost:5173']]);
        $this->withHeader('Origin', 'http://localhost:5173');
        $this->seed(RoleSeeder::class);
        $this->admin = Role::findByName('admin', 'web');
        $this->employee = Role::findByName('employee', 'web');
        $this->operator = User::factory()->create(['name' => 'Operator', 'email' => 'owner@example.com'])->assignRole($this->admin);
    }

    protected function signIn(array $abilities = [], ?User $user = null): void
    {
        $actor = $user ?? $this->operator;
        $role = $actor->roles()->sole();
        foreach ($abilities as $ability) {
            $role->givePermissionTo(Permission::firstOrCreate(
                ['name' => $ability, 'guard_name' => 'web'], ['alias_name' => 'Test '.$ability],
            ));
        }

        $this->actingAs($actor->fresh(), 'web');
    }

    protected function form(?User $user = null): array
    {
        return [
            'name' => 'Alex', 'email' => $user?->email ?? 'alex@example.com',
            'roleId' => $this->employee->id,
        ];
    }

    protected function creation(): array
    {
        return $this->form() + ['password' => 'Abcdefg1', 'status' => 1];
    }
}
