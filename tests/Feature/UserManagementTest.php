<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\TestWith;
use Spatie\Permission\Models\Role;

final class UserManagementTest extends UserManagementTestCase
{
    public function test_creation_normalizes_email_hashes_password_and_assigns_exactly_one_role(): void
    {
        $this->signIn(['create_users', 'assign_user_roles']);
        $input = ['name' => '  New Staff  ', 'email' => '  ALEX@EXAMPLE.COM ', 'status' => '0'] + $this->creation();
        $response = $this->postJson(self::USERS, $input)->assertCreated()->assertJsonMissingPath('data.password')
            ->assertJsonPath('data.status', 0)->assertJsonPath('data.role.name', 'employee')
            ->assertJsonPath('data.email', 'alex@example.com')->assertJsonPath('data.name', 'New Staff');
        $created = User::findOrFail($response->json('data.id'));
        $this->assertTrue(Hash::check($input['password'], $created->password));
        $this->assertSame($this->employee->id, $created->roles->sole()->id);
        $this->postJson(self::USERS, $input)->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertDatabaseCount('users', 2);
    }

    #[TestWith(['Abcdef1'])]
    #[TestWith(['lowercas1'])]
    #[TestWith(['UPPERCASE1'])]
    #[TestWith(['NoDigits'])]
    public function test_creation_reuses_the_auth_password_policy(string $password): void
    {
        $this->signIn(['create_users', 'assign_user_roles']);
        $this->postJson(self::USERS, ['password' => $password] + $this->creation())
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->assertDatabaseCount('users', 1);
    }

    public function test_rejects_missing_fields_direct_grants_other_guards_and_invalid_roles(): void
    {
        $this->signIn(['create_users', 'assign_user_roles']);
        $this->postJson(self::USERS, [])->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'password', 'roleId', 'status']);
        $this->postJson(self::USERS, [
            'name' => '  ', 'email' => 'invalid', 'status' => 3, 'permissions' => ['view_users'], 'roles' => [1, 2],
        ] + $this->creation())->assertUnprocessable()->assertJsonValidationErrors(['name', 'email', 'status', 'permissions', 'roles']);
        $shop = Role::create(['name' => 'admin', 'alias_name' => 'Shop', 'guard_name' => 'shop']);
        $other = Role::create(['name' => 'other', 'alias_name' => 'Other', 'guard_name' => 'web']);
        foreach ([$shop->id, $other->id, 234567, [$this->employee->id]] as $id) {
            $this->postJson(self::USERS, ['roleId' => $id] + $this->creation())
                ->assertUnprocessable()->assertJsonValidationErrors('roleId');
        }
        $this->assertDatabaseCount('users', 1);
    }

    public function test_general_put_accepts_unchanged_email_and_prevents_status_or_password_edits(): void
    {
        $this->signIn(['update_users']);
        $user = User::factory()->create()->assignRole('employee');
        $url = self::USERS.'/'.$user->id;
        $this->putJson($url, $this->form($user))->assertOk()->assertJsonPath('data.name', 'Alex');
        $this->putJson($url, ['email' => strtoupper($this->operator->email)] + $this->form($user))
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->putJson($url, ['password' => 'Changed9', 'status' => 0, 'permissionIds' => [1]] + $this->form($user))
            ->assertUnprocessable()->assertJsonValidationErrors(['password', 'status', 'permissionIds']);
        $this->patchJson($url, $this->form($user))->assertMethodNotAllowed();
        $this->deleteJson($url)->assertMethodNotAllowed();
        $this->assertSame($user->password, $user->fresh()->password);
        $this->assertSame(UserStatus::Active, $user->fresh()->status);
    }

    public function test_creation_and_replacement_need_separate_assignment_authorization(): void
    {
        $this->signIn(['update_users', 'create_users']);
        $target = User::factory()->create()->assignRole('employee');
        $this->postJson(self::USERS, $this->creation())->assertForbidden();
        $this->putJson(self::USERS.'/'.$target->id, ['roleId' => $this->admin->id] + $this->form($target))
            ->assertForbidden();
        $this->assertSame('employee', $target->fresh()->roles->sole()->name);
        $this->assertSame($target->name, $target->fresh()->name);
    }

    public function test_authorized_role_replacement_is_atomic_and_email_changes_revoke_codes(): void
    {
        Mail::fake();
        $target = User::factory()->create()->assignRole('employee');
        $this->postJson('/api/admin/auth/forgot-password', ['email' => $target->email])->assertOk();
        $this->assertDatabaseCount('admin_password_reset_otps', 1);
        $this->signIn(['update_users', 'assign_user_roles']);
        $input = ['roleId' => $this->admin->id, 'email' => ' NEW@EXAMPLE.COM '] + $this->form($target);
        $this->putJson(self::USERS.'/'.$target->id, $input)->assertOk()
            ->assertJsonPath('data.role.name', 'admin')->assertJsonPath('data.email', 'new@example.com');
        $this->assertSame('admin', $target->fresh()->roles->sole()->name);
        $this->assertDatabaseEmpty('admin_password_reset_otps');
    }

    public function test_non_admin_cannot_promote_self_create_an_admin_or_edit_an_admin_account(): void
    {
        $employee = User::factory()->create()->assignRole('employee');
        $this->signIn(['update_users', 'assign_user_roles', 'create_users', 'change_user_status'], $employee);
        $this->putJson(self::USERS.'/'.$employee->id, ['roleId' => $this->admin->id] + $this->form($employee))
            ->assertForbidden();
        $this->postJson(self::USERS, ['roleId' => $this->admin->id] + $this->creation())->assertForbidden();
        $this->putJson(self::USERS.'/'.$this->operator->id, $this->form($this->operator))->assertForbidden();
        $this->patchJson(self::USERS.'/'.$this->operator->id.'/status', ['status' => 0])->assertForbidden();
        $this->assertSame('employee', $employee->fresh()->roles->sole()->name);
        $this->assertTrue($this->operator->fresh()->isActiveStaff());
    }

    public function test_self_disable_and_last_active_admin_demotion_are_rejected(): void
    {
        $this->signIn(['update_users', 'assign_user_roles', 'change_user_status']);
        $url = self::USERS.'/'.$this->operator->id;
        $second = User::factory()->inactive()->create()->assignRole('admin');
        $this->patchJson($url.'/status', ['status' => 0])->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->putJson($url, $this->form($this->operator))->assertUnprocessable()
            ->assertJsonPath('errors.roleId.0', __('users.last_admin'));
        $this->assertSame('admin', $this->operator->fresh()->roles->sole()->name);

        $this->patchJson(self::USERS.'/'.$second->id.'/status', ['status' => 1])->assertOk();
        $this->putJson($url, $this->form($this->operator))->assertOk()->assertJsonPath('data.role.name', 'employee');
        $this->assertSame(1, User::role('admin')->where('status', 1)->count());
    }

    public function test_status_change_revokes_access_only_once_and_preserves_the_user(): void
    {
        $this->signIn(['change_user_status']);
        $target = User::factory()->create()->assignRole('employee');
        DB::table('sessions')->insert(['id' => 'old', 'user_id' => $target->id, 'payload' => '', 'last_activity' => time()]);
        $target->createToken('old');
        $url = self::USERS.'/'.$target->id.'/status';
        $this->patchJson($url, ['status' => 3])->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->patchJson($url, ['status' => 0, 'roleId' => $this->admin->id])
            ->assertUnprocessable()->assertJsonValidationErrors('roleId');
        $this->patchJson($url, ['status' => 0])->assertOk()->assertJsonPath('data', ['id' => $target->id, 'status' => 0]);
        $first = $target->fresh()->updated_at;
        $this->travel(2)->seconds();
        $this->patchJson($url, ['status' => '0'])->assertOk();
        $this->assertTrue($first->equalTo($target->fresh()->updated_at));
        $this->patchJson($url, ['status' => 1])->assertOk()->assertJsonPath('data.status', 1);
        $this->assertDatabaseEmpty('sessions');
        $this->assertDatabaseEmpty('personal_access_tokens');
        $this->assertDatabaseCount('users', 2);
    }
}
