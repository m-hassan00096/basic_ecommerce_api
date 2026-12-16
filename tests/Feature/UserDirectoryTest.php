<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use Spatie\Permission\Models\Role;

final class UserDirectoryTest extends UserManagementTestCase
{
    public function test_management_requires_a_staff_session_and_explicit_grants_for_every_operation(): void
    {
        $url = self::USERS.'/'.$this->operator->id;
        $this->getJson(self::USERS)->assertUnauthorized();
        $this->signIn();
        $this->getJson('/api/admin/auth/me')->assertOk();
        $this->getJson(self::USERS)->assertForbidden();
        $this->getJson($url)->assertForbidden();
        $this->getJson('/api/admin/roles')->assertForbidden();
        $this->postJson(self::USERS, $this->creation())->assertForbidden();
        $this->putJson($url, $this->form($this->operator))->assertForbidden();
        $this->patchJson($url.'/status', ['status' => 0])->assertForbidden();
        $this->deleteJson($url)->assertMethodNotAllowed();
        $this->patchJson($url)->assertMethodNotAllowed();
        $this->assertDatabaseCount('users', 1);
    }

    public function test_directory_is_unavailable_to_inactive_staff(): void
    {
        $staff = User::factory()->inactive()->create()->assignRole($this->employee);
        $this->signIn(['view_users'], $staff);
        $this->getJson(self::USERS)->assertForbidden();
        $this->assertGuest('web');
    }

    public function test_staff_without_a_role_can_be_found_and_repaired_without_receiving_access(): void
    {
        $target = User::factory()->create();
        $this->signIn(['view_users', 'update_users', 'assign_user_roles']);
        $this->getJson(self::USERS)->assertOk()->assertJsonPath('data.0.id', $target->id)
            ->assertJsonPath('data.0.role', null);
        $url = self::USERS.'/'.$target->id;
        $this->getJson($url)->assertOk()->assertJsonPath('data.role', null);
        $this->assertFalse($target->isActiveStaff());
        $this->putJson($url, $this->form($target))->assertOk()->assertJsonPath('data.role.name', 'employee');
        $this->assertTrue($target->fresh()->isActiveStaff());
    }

    public function test_an_unrecognized_role_cannot_use_staff_grants(): void
    {
        $other = Role::create(['name' => 'legacy', 'alias_name' => 'Legacy', 'guard_name' => 'web']);
        $staff = User::factory()->create()->assignRole($other);
        $this->signIn(['view_users'], $staff);
        $this->getJson(self::USERS)->assertForbidden();
        $this->assertGuest('web');
    }

    public function test_selector_only_exposes_seeded_staff_roles_and_display_aliases_are_independent(): void
    {
        $this->signIn(['view_users']);
        $this->admin->update(['alias_name' => 'Manager']);
        Role::create(['name' => 'other', 'alias_name' => 'Other', 'guard_name' => 'web']);
        Role::create(['name' => 'admin', 'alias_name' => 'Store', 'guard_name' => 'shop']);

        $role = ['id' => $this->admin->id, 'name' => 'admin', 'aliasName' => 'Manager'];
        $this->getJson('/api/admin/roles')->assertOk()->assertExactJson([
            'data' => [$role, ['id' => $this->employee->id, 'name' => 'employee', 'aliasName' => 'Employee']],
            'message' => null, 'success' => true,
        ]);
        $this->postJson('/api/admin/roles')->assertMethodNotAllowed();
        $this->getJson(self::USERS)->assertOk()->assertJsonPath('data', [[
            'id' => $this->operator->id, 'name' => 'Operator', 'email' => 'owner@example.com', 'status' => 1, 'role' => $role,
        ]]);
        $this->getJson(self::USERS.'/'.$this->operator->id)->assertOk()
            ->assertJsonPath('data.role', $role)->assertJsonPath('data.avatarUrl', null)
            ->assertJsonMissingPath('data.password')->assertJsonMissingPath('data.permissions');
        $this->getJson(self::USERS.'/123456')->assertNotFound();
    }

    public function test_filters_group_name_and_email_search_and_preserve_zero(): void
    {
        $this->signIn(['view_users']);
        $name = User::factory()->inactive()->create(['name' => 'Alex Brown', 'email' => 'one@example.org'])->assignRole($this->employee);
        $email = User::factory()->inactive()->create(['name' => 'Ali', 'email' => 'sales.alex@example.org'])->assignRole($this->employee);
        User::factory()->create(['email' => 'alex@example.org'])->assignRole('admin');
        User::factory()->inactive()->create(['email' => 'other.alex@example.org'])->assignRole('admin');
        User::factory()->create(['email' => 'active.alex@example.org'])->assignRole('employee');

        $path = self::USERS.'?filter[status]=0&filter[role]='.$this->employee->id.'&filter[search]=%20aLeX%20';
        $page = $this->getJson($path.'&perPage=1')->assertOk()->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.id', $email->id)->assertJsonCount(1, 'data');
        $this->getJson($page->json('links.next'))->assertOk()->assertJsonPath('meta.currentPage', 2)
            ->assertJsonPath('data.0.id', $name->id)->assertJsonPath('meta.total', 2);
        $this->getJson(self::USERS.'?filter[status]=0')->assertOk()->assertJsonPath('meta.total', 3);
        $this->getJson(self::USERS.'?filter[role]='.$this->employee->id)->assertOk()->assertJsonPath('meta.total', 3);
        $this->getJson(self::USERS.'?filter[search]=%20')->assertOk()->assertJsonPath('meta.total', 6);
        $this->getJson(self::USERS.'?filter[search]=nothing007')->assertOk()->assertJsonPath('data', []);
    }

    public function test_search_handles_literal_wildcards_and_commas(): void
    {
        $this->signIn(['view_users']);
        $staff = User::factory()->create(['name' => 'Ali, 100%_'])->assignRole($this->employee);
        foreach (['%', '_', 'Ali, 100'] as $text) {
            $this->getJson(self::USERS.'?filter[search]='.rawurlencode($text))
                ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $staff->id);
        }
    }

    #[TestWith(['filter[status]=2', 'filter.status'])]
    #[TestWith(['filter[role]=999999', 'filter.role'])]
    #[TestWith(['filter[search][]=test', 'filter.search'])]
    #[TestWith(['filter[status]=0,1', 'filter.status'])]
    #[TestWith(['filter[unexpected]=1', 'filter'])]
    #[TestWith(['page=0', 'page'])]
    #[TestWith(['perPage=101', 'perPage'])]
    #[TestWith(['sort=name', 'sort'])]
    public function test_invalid_options_return_validation_errors(string $query, string $key): void
    {
        $this->signIn(['view_users']);
        $this->getJson(self::USERS.'?'.$query)->assertUnprocessable()->assertJsonValidationErrors($key);
    }

    public function test_role_queries_do_not_grow_with_the_page_size(): void
    {
        $this->signIn(['view_users']);
        User::factory()->count(16)->create()->each(fn (User $user) => $user->assignRole($this->employee));
        $this->getJson(self::USERS)->assertOk();
        DB::enableQueryLog();
        $counts = [];
        foreach ([1, 15] as $size) {
            DB::flushQueryLog();
            $this->getJson(self::USERS.'?perPage='.$size)->assertOk()->assertJsonCount($size, 'data');
            $counts[] = count(DB::getQueryLog());
        }
        DB::disableQueryLog();

        $this->assertGreaterThan(0, $counts[0]);
        $this->assertSame($counts[0], $counts[1]);
    }
}
