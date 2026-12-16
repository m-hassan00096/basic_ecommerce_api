<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

final class StaffProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['sanctum.stateful' => ['localhost:5173']]);
        $this->withHeader('Origin', 'http://localhost:5173');
    }

    public function test_anonymous_profile_requests_return_json_without_redirecting(): void
    {
        $this->get('/api/admin/auth/me')->assertUnauthorized()
            ->assertJsonPath('message', __('api.errors.401'));
    }

    public function test_only_the_authenticated_staff_member_is_returned_with_display_labels(): void
    {
        $this->seed(RoleSeeder::class);
        $role = Role::findByName('employee');
        $permission = Permission::create(['name' => 'test_view', 'alias_name' => 'Read demo']);
        $role->givePermissionTo($permission);
        $staff = User::factory()->create()->assignRole($role);
        $other = User::factory()->create()->assignRole('admin');

        $this->actingAs($staff, 'web')->getJson('/api/admin/auth/me?id='.$other->id)
            ->assertOk()->assertExactJson([
                'success' => true,
                'message' => null,
                'data' => [
                    'id' => $staff->id, 'name' => $staff->name, 'email' => $staff->email,
                    'status' => 1, 'avatarUrl' => null,
                    'role' => ['id' => $role->id, 'name' => 'employee', 'aliasName' => 'Employee'],
                    'permissions' => [['id' => $permission->id, 'name' => 'test_view', 'aliasName' => 'Read demo']],
                ],
            ]);
    }

    #[TestWith(['PUT'])]
    #[TestWith(['PATCH'])]
    #[TestWith(['POST'])]
    #[TestWith(['DELETE'])]
    public function test_profile_is_read_only(string $method): void
    {
        $this->seed(RoleSeeder::class);
        $staff = User::factory()->create()->assignRole('admin');
        $this->actingAs($staff, 'web')->json($method, '/api/admin/auth/me', ['name' => 'Changed'])
            ->assertMethodNotAllowed()->assertHeader('Allow', 'GET, HEAD');
        $this->assertSame($staff->name, $staff->fresh()->name);
    }

    public function test_disabled_staff_lose_existing_access(): void
    {
        $this->seed(RoleSeeder::class);
        $staff = User::factory()->inactive()->create()->assignRole('employee');
        $this->actingAs($staff, 'web')->getJson('/api/admin/auth/me')->assertForbidden();
        $this->assertGuest('web');
    }
}
