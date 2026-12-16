<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

final class StaffPasswordTest extends TestCase
{
    use RefreshDatabase;

    private const PATH = '/api/admin/auth/password';

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['sanctum.stateful' => ['localhost:5173']]);
        $this->withHeader('Origin', 'http://localhost:5173');
        $this->seed(RoleSeeder::class);
        $this->staff = User::factory()->create(['password' => 'Example7'])->assignRole('employee');
    }

    public function test_change_requires_an_active_session_and_put(): void
    {
        $this->putJson(self::PATH, $this->payload())->assertUnauthorized();
        $this->actingAs($this->staff, 'web')->patchJson(self::PATH, $this->payload())->assertMethodNotAllowed();
        $this->staff->status = UserStatus::Inactive;
        $this->putJson(self::PATH, $this->payload())->assertForbidden();
    }

    public function test_change_rotates_current_session_invalidates_other_access_and_preserves_unrelated_users(): void
    {
        $other = User::factory()->create();
        $this->addSession($this->staff);
        $this->addSession($other);
        $this->staff->createToken('old-device');
        $this->postJson('/api/admin/auth/forgot-password', ['email' => $this->staff->email])->assertOk();
        $this->assertDatabaseCount('admin_password_reset_otps', 1);
        $this->actingAs($this->staff, 'web');
        $before = session()->getId();

        $this->putJson(self::PATH, $this->payload() + ['userId' => $other->id])->assertNoContent();

        $this->assertNotSame($before, session()->getId());
        $this->assertAuthenticatedAs($this->staff, 'web');
        $this->assertTrue(Hash::check('Abcdefg1', $this->staff->fresh()->password));
        $this->assertSame($other->password, $other->fresh()->password);
        $this->assertDatabaseMissing('sessions', ['user_id' => $this->staff->id]);
        $this->assertDatabaseHas('sessions', ['user_id' => $other->id]);
        $this->assertDatabaseEmpty('personal_access_tokens');
        $this->assertDatabaseEmpty('admin_password_reset_otps');
    }

    public function test_current_password_is_checked_against_the_latest_hash_and_attempts_are_limited(): void
    {
        $this->actingAs($this->staff, 'web');
        $this->staff->fresh()->update(['password' => 'Newer123']);
        for ($i = 0; $i < 5; $i++) {
            $this->putJson(self::PATH, $this->payload())->assertUnprocessable()->assertJsonValidationErrors('currentPassword');
        }

        $this->putJson(self::PATH, $this->payload())->assertTooManyRequests()->assertHeader('Retry-After');
        $this->assertTrue(Hash::check('Newer123', $this->staff->fresh()->password));
    }

    #[TestWith(['Abcdef1'])]
    #[TestWith(['abcdefg1'])]
    #[TestWith(['ABCDEFG1'])]
    #[TestWith(['Abcdefgh'])]
    public function test_change_and_reset_share_the_password_policy(string $weak): void
    {
        $payload = $this->payload($weak);
        $this->postJson('/api/admin/auth/reset-password', $payload + [
            'email' => $this->staff->email, 'otp' => '012345',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->actingAs($this->staff, 'web')->putJson(self::PATH, $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->assertSame($this->staff->password, $this->staff->fresh()->password);
    }

    public function test_password_fields_preserve_whitespace_and_require_camel_case_confirmation(): void
    {
        $this->actingAs($this->staff, 'web');
        $payload = $this->payload(' Abcdef1 ');
        $this->putJson(self::PATH, ['currentPassword' => ' Example7'] + $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('currentPassword');
        $this->putJson(self::PATH, ['passwordConfirmation' => 'Abcdef1'] + $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('passwordConfirmation');
        $this->putJson(self::PATH, $payload)->assertNoContent();
        $this->assertTrue(Hash::check(' Abcdef1 ', $this->staff->fresh()->password));
    }

    public function test_disabling_and_reactivating_does_not_restore_sessions_tokens_or_pending_codes(): void
    {
        $this->addSession($this->staff);
        $this->staff->createToken('old-device');
        $this->postJson('/api/admin/auth/forgot-password', ['email' => $this->staff->email])->assertOk();
        $this->assertDatabaseCount('admin_password_reset_otps', 1);

        $this->staff->status = UserStatus::Inactive;
        $this->staff->save();
        $this->staff->status = UserStatus::Active;
        $this->staff->save();

        $this->assertDatabaseEmpty('admin_password_reset_otps');
        $this->assertDatabaseEmpty('sessions');
        $this->assertDatabaseEmpty('personal_access_tokens');
    }

    private function payload(string $password = 'Abcdefg1'): array
    {
        return ['currentPassword' => 'Example7', 'password' => $password, 'passwordConfirmation' => $password];
    }

    private function addSession(User $staff): void
    {
        DB::table('sessions')->insert([
            'id' => 'session-'.$staff->id, 'user_id' => $staff->id,
            'payload' => '', 'last_activity' => time(),
        ]);
    }
}
