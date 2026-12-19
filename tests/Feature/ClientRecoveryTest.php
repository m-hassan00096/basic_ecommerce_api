<?php

namespace Tests\Feature;

use App\Actions\Clients\SetClientStatusAction;
use App\Enums\ClientOtpPurpose;
use App\Enums\ClientStatus;
use App\Mail\ClientVerificationCode;
use App\Models\Client;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

final class ClientRecoveryTest extends UserManagementTestCase
{
    private const AUTH = '/api/storefront/auth/';

    private const REPLACEMENT = ['password' => 'OtherPass2', 'passwordConfirmation' => 'OtherPass2'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        Mail::fake();
    }

    public function test_missing_offline_suspended_and_deleted_customers_cannot_recover_or_sign_in(): void
    {
        $offline = Client::factory()->create();
        $suspended = Client::factory()->registered()->create(['status' => 0]);
        $deleted = Client::factory()->registered()->create();
        $deleted->delete();
        foreach (['missing@example.com', $offline->email, $suspended->email, $deleted->email] as $email) {
            $this->postJson(self::AUTH.'forgot-password', compact('email'))->assertExactJson([
                'success' => true, 'message' => __('clients.sent'), 'data' => null,
            ]);
            $this->postJson(self::AUTH.'login', compact('email') + ['password' => 'Example7'])->assertJsonValidationErrors('email');
        }
        Mail::assertNothingSent();
        $this->assertDatabaseCount('client_otp_challenges', 0);
    }

    public function test_recovery_resend_replaces_the_previous_code_and_reset_invalidates_the_session(): void
    {
        $client = Client::factory()->registered()->create(['email' => $this->operator->email]);
        $email = ['email' => $client->email];
        $this->postJson(self::AUTH.'login', $email + ['password' => 'Example7'])->assertOk();
        $this->postJson(self::AUTH.'forgot-password', $email)->assertOk();
        $mail = Mail::sent(ClientVerificationCode::class)->sole();
        $this->assertSame(ClientOtpPurpose::Recovery, $mail->purpose);
        $this->assertDatabaseCount('admin_password_reset_otps', 0);
        $this->postJson(self::AUTH.'resend-otp', $email + ['purpose' => 'recovery'])->assertOk();
        Mail::assertSent(ClientVerificationCode::class, 1);
        $this->travel(60)->seconds();
        $this->postJson(self::AUTH.'resend-otp', $email + ['purpose' => 'recovery'])->assertOk();
        $otp = Mail::sent(ClientVerificationCode::class)->last()->code;
        $this->assertNotSame($mail->code, $otp);
        $reset = $email + self::REPLACEMENT;
        $this->postJson(self::AUTH.'reset-password', $reset + ['otp' => $mail->code])->assertJsonValidationErrors('otp');
        $this->postJson(self::AUTH.'reset-password', $reset + compact('otp'))->assertNoContent();
        $this->postJson(self::AUTH.'reset-password', $reset + compact('otp'))->assertJsonValidationErrors('otp');
        $this->assertTrue(Hash::check('OtherPass2', $client->fresh()->password));
        Auth::forgetGuards();
        $this->getJson(self::AUTH.'me')->assertUnauthorized();
        $this->postJson(self::AUTH.'login', $email + ['password' => 'OtherPass2'])->assertOk();
    }

    public function test_five_failed_attempts_and_five_minutes_each_retire_a_challenge(): void
    {
        $client = Client::factory()->registered()->create();
        $email = ['email' => $client->email];
        $this->postJson(self::AUTH.'forgot-password', $email)->assertOk();
        $otp = Mail::sent(ClientVerificationCode::class)->sole()->code;
        $wrong = $otp === '000000' ? '999999' : '000000';
        for ($i = 1; $i <= 5; $i++) {
            $this->postJson(self::AUTH.'reset-password', $email + self::REPLACEMENT + ['otp' => $wrong])->assertJsonValidationErrors('otp');
            if ($i < 5) {
                $this->assertDatabaseHas('client_otp_challenges', ['failed_attempts' => $i]);
            }
        }
        $this->assertDatabaseCount('client_otp_challenges', 0);
        $this->postJson(self::AUTH.'reset-password', $email + self::REPLACEMENT + compact('otp'))->assertJsonValidationErrors('otp');
        $this->travel(1)->minute();
        $this->postJson(self::AUTH.'forgot-password', $email)->assertOk();
        $otp = Mail::sent(ClientVerificationCode::class)->last()->code;
        $this->travel(5)->minutes();
        $this->postJson(self::AUTH.'reset-password', $email + self::REPLACEMENT + compact('otp'))->assertJsonValidationErrors('otp');
        $this->assertTrue(Hash::check('Example7', $client->fresh()->password));
        $this->assertDatabaseCount('client_otp_challenges', 0);
    }

    public function test_authenticated_change_keeps_current_session_only_and_invalidates_recovery(): void
    {
        $client = Client::factory()->registered()->create();
        $email = ['email' => $client->email];
        $this->putJson(self::AUTH.'password', self::REPLACEMENT)->assertUnauthorized();
        $this->postJson(self::AUTH.'login', $email + ['password' => 'Example7'])->assertOk();
        $this->postJson(self::AUTH.'forgot-password', $email)->assertOk();
        $this->putJson(self::AUTH.'password', self::REPLACEMENT + ['currentPassword' => 'wrong'])->assertJsonValidationErrors('currentPassword');
        $this->putJson(self::AUTH.'password', self::REPLACEMENT + ['currentPassword' => 'Example7'])->assertNoContent();
        $this->assertDatabaseCount('client_otp_challenges', 0);
        $this->getJson(self::AUTH.'me')->assertOk();
        $this->withSession(['client_version' => $client->session_version])->getJson(self::AUTH.'me')->assertUnauthorized();
        $this->assertTrue(Hash::check('OtherPass2', $client->fresh()->password));
    }

    public function test_login_rate_limit_and_session_requirement(): void
    {
        $client = Client::factory()->registered()->create();
        $form = ['email' => $client->email, 'password' => 'bad'];
        for ($i = 0; $i < 5; $i++) {
            $this->postJson(self::AUTH.'login', $form)->assertUnprocessable();
        }
        $this->postJson(self::AUTH.'login', ['email' => strtoupper($client->email)] + $form)->assertTooManyRequests();
        $this->withHeader('Origin', 'https://unknown.example')->postJson(self::AUTH.'login', ['email' => 'other@example.com'] + $form)->assertBadRequest();
    }

    public function test_mail_failure_does_not_expose_transport_or_leave_a_usable_challenge(): void
    {
        $client = Client::factory()->registered()->create();
        Mail::shouldReceive('mailer')->with('smtp')->once()->andThrow(new RuntimeException('sensitive transport failure'));
        $this->postJson(self::AUTH.'forgot-password', ['email' => $client->email])->assertOk()->assertDontSee('sensitive');
        $this->assertDatabaseCount('client_otp_challenges', 0);
    }

    public function test_suspension_cancels_recovery_codes(): void
    {
        $client = Client::factory()->registered()->create();
        $this->postJson(self::AUTH.'forgot-password', ['email' => $client->email])->assertOk();
        $this->assertDatabaseCount('client_otp_challenges',1);
        app(SetClientStatusAction::class)->execute($client,ClientStatus::Suspended);
        $this->assertDatabaseCount('client_otp_challenges',0);
    }
}
