<?php

namespace Tests\Feature;

use App\Mail\StaffPasswordResetCode;
use App\Models\User;
use App\Services\Admin\Auth\PasswordResetCodes;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

final class StaffRecoveryTest extends TestCase
{
    use RefreshDatabase;

    private const FORGOT = '/api/admin/auth/forgot-password';

    private const RESET = '/api/admin/auth/reset-password';

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        Mail::fake();
        $this->seed(RoleSeeder::class);
        $this->staff = User::factory()->create(['password' => 'Example7'])->assignRole('admin');
    }

    public function test_recovery_responds_identically_but_only_emails_active_staff(): void
    {
        $disabled = User::factory()->inactive()->create()->assignRole('employee');
        $unassigned = User::factory()->create();
        $this->postJson(self::FORGOT, ['email' => 'invalid'])->assertUnprocessable()->assertJsonValidationErrors('email');
        foreach (['missing@example.com', $disabled->email, $unassigned->email, strtoupper($this->staff->email)] as $email) {
            $response = $this->postJson(self::FORGOT, compact('email'))->assertOk()->assertExactJson([
                'success' => true, 'message' => __('recovery.requested'), 'data' => null,
            ]);
            $response->assertHeader('Content-Length', (string) strlen($response->getContent()));
            $this->postJson(self::FORGOT, ['email' => strtolower($email)])->assertTooManyRequests();
        }

        Mail::assertSent(StaffPasswordResetCode::class, 1);
        $mail = Mail::sent(StaffPasswordResetCode::class)->first();
        $this->assertTrue($mail->hasTo($this->staff->email));
        $this->assertSame('smtp', $mail->mailer);
        $this->assertMatchesRegularExpression('/\A[0-9]{6}\z/', $mail->code);
        $mail->assertSeeInText($mail->code);
        $this->assertDatabaseCount('admin_password_reset_otps', 1);
        $record = DB::table('admin_password_reset_otps')->first();
        $this->assertSame($this->staff->id, $record->user_id);
        $this->assertSame(64, strlen($record->code_digest));
        $this->assertNotSame(hash('sha256', $mail->code), $record->code_digest);
    }

    public function test_reset_revokes_existing_access_and_consumes_the_code_exactly_once(): void
    {
        $code = $this->requestCode();
        $this->staff->createToken('old-device');
        DB::table('sessions')->insert([
            'user_id' => $this->staff->id, 'id' => 'other-session', 'payload' => '', 'last_activity' => time(),
        ]);
        config(['sanctum.stateful' => ['localhost:5173']]);
        $this->actingAs($this->staff, 'web')->withHeader('Origin', 'http://localhost:5173');
        $this->postJson(self::RESET, $this->payload($code))->assertNoContent();
        $this->assertGuest('web');
        $this->assertDatabaseEmpty('admin_password_reset_otps');
        $this->assertDatabaseEmpty('sessions');
        $this->assertDatabaseEmpty('personal_access_tokens');
        $this->postJson(self::RESET, $this->payload($code, 'Another9'))->assertUnprocessable()->assertJsonValidationErrors('otp');
        $this->assertTrue(Hash::check('Abcdefg1', $this->staff->fresh()->password));
        $this->postJson('/api/admin/auth/login', ['email' => $this->staff->email, 'password' => 'Example7'])
            ->assertUnprocessable();
        $this->postJson('/api/admin/auth/login', ['email' => $this->staff->email, 'password' => 'Abcdefg1'])->assertOk();
    }

    public function test_malformed_codes_and_invalid_confirmation_never_consume_a_valid_code(): void
    {
        $code = $this->requestCode();
        foreach ([123456, '12345', '1234567', '12345a', ' 123456'] as $input) {
            $this->postJson(self::RESET, ['otp' => $input] + $this->payload($code))
                ->assertUnprocessable()->assertJsonValidationErrors('otp');
        }

        $this->postJson(self::RESET, ['passwordConfirmation' => 'Mismatch8'] + $this->payload($code))
            ->assertUnprocessable()->assertJsonValidationErrors('passwordConfirmation');
        $this->assertDatabaseHas('admin_password_reset_otps', ['failed_attempts' => 0]);
        $this->postJson(self::RESET, $this->payload($code))->assertNoContent();
    }

    public function test_a_six_digit_string_including_leading_zeroes_is_accepted(): void
    {
        $this->requestCode();
        $code = '001234';
        $staff = $this->staff;
        $sent = DB::table('admin_password_reset_otps')->value('sent_at');
        $digest = hash_hmac('sha256', "staff-password-reset|{$staff->id}|{$staff->email}|{$sent}|{$code}", app('encrypter')->getKey());
        DB::table('admin_password_reset_otps')->update(['code_digest' => $digest]);
        $this->postJson(self::RESET, $this->payload($code))->assertNoContent();
    }

    public function test_resend_at_sixty_seconds_replaces_the_previous_code_and_stale_cleanup_is_safe(): void
    {
        $first = $this->requestCode();
        $staleDigest = DB::table('admin_password_reset_otps')->value('code_digest');
        $this->travel(59)->seconds();
        $this->postJson(self::FORGOT, ['email' => strtoupper($this->staff->email)])->assertTooManyRequests();
        Mail::assertSent(StaffPasswordResetCode::class, 1);
        $this->travel(1)->second();
        $second = $this->requestCode();
        $this->assertNotSame($first, $second);
        app(PasswordResetCodes::class)->invalidate($this->staff, $staleDigest);
        $this->assertDatabaseCount('admin_password_reset_otps', 1);
        $this->rejectCode($first);
        $this->postJson(self::RESET, $this->payload($second))->assertNoContent();
    }

    public function test_expiry_at_five_minutes_and_nonexistent_users_have_the_same_error(): void
    {
        $code = $this->requestCode();
        $this->travel(5)->minutes();
        $this->rejectCode($code);
        $this->assertDatabaseEmpty('admin_password_reset_otps');
        $this->postJson(self::RESET, ['email' => 'missing@example.com'] + $this->payload($code))
            ->assertUnprocessable()->assertJsonPath('errors.otp.0', __('recovery.invalid'));
        $this->assertSame($this->staff->password, $this->staff->fresh()->password);
    }

    public function test_a_correct_code_at_the_end_of_its_lifetime_still_works_after_four_failures(): void
    {
        $code = $this->requestCode();
        for ($i = 1; $i <= 4; $i++) {
            $this->rejectCode($this->wrongCode($code));
            $this->assertDatabaseHas('admin_password_reset_otps', ['failed_attempts' => $i]);
        }
        $this->travel(299)->seconds();
        $this->postJson(self::RESET, $this->payload($code))->assertNoContent();
    }

    public function test_fifth_failure_removes_the_code_and_verification_throttling_survives_resend(): void
    {
        $code = $this->requestCode();
        for ($i = 0; $i < 5; $i++) {
            $this->rejectCode($this->wrongCode($code));
        }
        $this->assertDatabaseEmpty('admin_password_reset_otps');
        $this->rejectCode($code);
        $this->travel(1)->minute();
        $new = $this->requestCode();
        for ($i = 0; $i < 4; $i++) {
            $this->rejectCode($this->wrongCode($new));
        }
        $this->postJson(self::RESET, ['email' => strtoupper($this->staff->email)] + $this->payload($new))
            ->assertTooManyRequests()->assertHeader('Retry-After');
        $this->assertTrue(Hash::check('Example7', $this->staff->fresh()->password));
        $this->assertTrue($this->staff->fresh()->isActiveStaff());
    }

    public function test_email_change_or_loss_of_staff_role_invalidates_recovery(): void
    {
        $code = $this->requestCode();
        $this->staff->update(['email' => 'changed@example.com']);
        $this->assertDatabaseEmpty('admin_password_reset_otps');
        $this->rejectCode($code);

        $next = $this->requestCode();
        $this->staff->removeRole('admin');
        $this->rejectCode($next);
        $this->assertTrue(Hash::check('Example7', $this->staff->fresh()->password));
    }

    public function test_failed_write_rolls_back_password_access_and_otp_together(): void
    {
        $code = $this->requestCode();
        $this->staff->createToken('old-device');
        DB::table('sessions')->insert([
            'user_id' => $this->staff->id, 'id' => 'preserved-session', 'payload' => '', 'last_activity' => time(),
        ]);
        $fail = true;
        User::updated(function (User $staff) use (&$fail): void {
            if ($fail && $staff->wasChanged('password')) {
                throw new RuntimeException('Simulated write failure');
            }
        });

        $this->postJson(self::RESET, $this->payload($code))->assertServerError();
        $this->assertSame($this->staff->password, $this->staff->fresh()->password);
        $this->assertDatabaseCount('personal_access_tokens', 1);
        $this->assertDatabaseCount('admin_password_reset_otps', 1);

        $this->assertDatabaseHas('sessions', ['id' => 'preserved-session']);
        $fail = false;
        $this->postJson(self::RESET, $this->payload($code))->assertNoContent();
        $this->assertDatabaseEmpty('personal_access_tokens');
        $this->assertDatabaseEmpty('sessions');
        $this->assertDatabaseEmpty('admin_password_reset_otps');
    }

    public function test_delivery_failure_discards_the_code_without_exposing_transport_details(): void
    {
        Log::spy();
        Mail::shouldReceive('mailer')->with('smtp')->once()->andThrow(new RuntimeException('sensitive transport failure'));
        $this->postJson(self::FORGOT, ['email' => $this->staff->email])
            ->assertOk()->assertJsonPath('message', __('recovery.requested'));
        $this->assertDatabaseEmpty('admin_password_reset_otps');
        Log::shouldHaveReceived('warning')->once()->with('Staff recovery email delivery failed.');
        $this->postJson(self::FORGOT, ['email' => $this->staff->email])->assertTooManyRequests();
    }

    private function requestCode(): string
    {
        $this->postJson(self::FORGOT, ['email' => $this->staff->email])->assertOk();

        return Mail::sent(StaffPasswordResetCode::class)->last()->code;
    }

    private function rejectCode(string $code): void
    {
        $this->postJson(self::RESET, $this->payload($code))
            ->assertUnprocessable()->assertJsonPath('errors.otp.0', __('recovery.invalid'));
    }

    private function wrongCode(string $code): string
    {
        return $code === '000000' ? '000001' : '000000';
    }

    private function payload(string $code, string $password = 'Abcdefg1'): array
    {
        return ['email' => $this->staff->email, 'otp' => $code, 'password' => $password, 'passwordConfirmation' => $password];
    }
}
