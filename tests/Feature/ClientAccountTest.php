<?php

namespace Tests\Feature;

use App\Actions\Clients\DeleteClientAction;
use App\Actions\Clients\SaveAddressAction;
use App\Actions\Clients\SetClientStatusAction;
use App\Enums\ClientOtpPurpose;
use App\Enums\ClientStatus;
use App\Mail\ClientVerificationCode;
use App\Models\Client;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

final class ClientAccountTest extends UserManagementTestCase
{
    private const AUTH = '/api/storefront/auth/';

    private const CONTACT = ['name' => 'Mona', 'phone' => '01012345678', 'email' => 'owner@example.com'];

    private const PASSWORD = ['password' => 'Example7', 'passwordConfirmation' => 'Example7'];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->freezeSecond();
    }

    public function test_email_registration_verification_login_and_logout_are_independent_from_staff(): void
    {
        $auth = self::AUTH;
        $this->postJson($auth.'register', ['email' => 'OWNER@EXAMPLE.COM'] + self::CONTACT)->assertOk()->assertJsonPath('data', null);
        $this->assertDatabaseCount('clients', 0);
        $login = ['email' => self::CONTACT['email'], 'password' => 'Example7'];
        $this->postJson($auth.'login', $login)->assertJsonValidationErrors('email');
        $mail = Mail::sent(ClientVerificationCode::class)->sole();
        $mail->assertSeeInText($mail->code);
        $this->assertSame(ClientOtpPurpose::Registration, $mail->purpose);
        $this->assertTrue($mail->hasTo($this->operator->email));
        $this->assertDatabaseMissing('client_otp_challenges', ['code_digest' => $mail->code]);
        $verify = ['email' => $login['email'], 'otp' => $mail->code] + self::PASSWORD;
        $this->postJson($auth.'reset-password', $verify)->assertJsonValidationErrors('otp');
        $this->postJson($auth.'verify-email', ['password' => 'lowercase'] + $verify)->assertJsonValidationErrors('password');
        $this->postJson($auth.'verify-email', $verify)->assertNoContent();
        $this->postJson($auth.'verify-email', $verify)->assertJsonValidationErrors('otp');
        $client = Client::sole();
        $this->assertTrue($client->hasAccount() && Hash::check('Example7', $client->password));
        $this->assertSame('+201012345678', $client->phone);
        $this->getJson($auth.'me')->assertUnauthorized();
        $this->postJson($auth.'login', ['email' => $client->phone] + $login)->assertJsonValidationErrors('email');
        $this->postJson($auth.'login', $login)->assertOk()->assertJsonMissingPath('data.password');
        $this->assertGuest('web');
        $this->getJson('/api/admin/clients')->assertUnauthorized();
        $this->getJson($auth.'me')->assertJsonPath('data.name', 'Mona');
        $this->postJson($auth.'logout')->assertNoContent();
        $this->getJson($auth.'me')->assertUnauthorized();
        $this->signIn(['view_clients']);
        $this->getJson($auth.'me')->assertUnauthorized();
    }

    public function test_activation_requires_authorized_ownership_confirmation_and_preserves_the_contact(): void
    {
        $client = Client::factory()->create(['phone' => '+201012345678', 'email' => null]);
        app(SaveAddressAction::class)->execute($client, ['city' => 'Giza', 'governorate' => 'Giza', 'address' => 'Home']);
        $this->postJson(self::AUTH.'register', self::CONTACT)->assertOk();
        Mail::assertNothingSent();
        $url = '/api/admin/clients/'.$client->id.'/activation';
        $email = ['email' => self::CONTACT['email']];
        $this->signIn();
        $this->postJson($url, $email)->assertForbidden();
        $this->signIn(['activate_client_accounts']);
        $this->postJson($url, $email)->assertJsonValidationErrors('ownershipConfirmed');
        $this->postJson($url, $email + ['ownershipConfirmed' => true])->assertOk();
        $mail = Mail::sent(ClientVerificationCode::class)->sole();
        $this->assertSame(ClientOtpPurpose::Activation, $mail->purpose);
        $data = $email + self::PASSWORD + ['otp' => $mail->code];
        $this->postJson(self::AUTH.'verify-email', $data)->assertJsonValidationErrors('otp');
        $this->postJson(self::AUTH.'verify-email', $data + ['purpose' => 'activation'])->assertNoContent();
        $this->assertSame($client->id, Client::sole()->id);
        $this->assertTrue($client->refresh()->canSignIn());
        $this->assertSame('Home', $client->addresses()->sole()->address);
    }

    public function test_contact_edit_and_suspension_invalidate_invitations(): void
    {
        $this->signIn(['activate_client_accounts', 'update_clients', 'change_client_status']);
        $client = Client::factory()->create(['email' => null]);
        $url = '/api/admin/clients/'.$client->id;
        $invite = ['email' => 'new@example.com', 'ownershipConfirmed' => true];
        $this->postJson($url.'/activation', $invite)->assertOk();
        $this->assertDatabaseCount('client_otp_challenges', 1);
        $this->putJson($url, ['name' => 'Mona', 'phone' => '01000000000'])->assertOk();
        $this->assertDatabaseCount('client_otp_challenges', 0);
        $this->postJson($url.'/activation', $invite)->assertOk();
        $this->patchJson($url.'/status', ['status' => 0])->assertOk();
        $this->postJson($url.'/activation', $invite)->assertOk();
        $this->assertDatabaseCount('client_otp_challenges', 0);
        $this->assertFalse($client->fresh()->hasAccount());
    }

    public function test_online_registration_after_permitted_deletion_never_restores_an_old_profile(): void
    {
        $client = Client::factory()->registered()->create(['phone' => '+201012345678', 'email' => self::CONTACT['email']]);
        app(DeleteClientAction::class)->execute($client);
        $this->postJson(self::AUTH.'register', self::CONTACT)->assertOk();
        $otp = Mail::sent(ClientVerificationCode::class)->sole()->code;
        $this->postJson(self::AUTH.'verify-email', ['otp' => $otp, 'email' => $client->email] + self::PASSWORD)->assertNoContent();
        $this->assertNotSame($client->id, Client::sole()->id);
        $this->assertSoftDeleted($client);
    }

    public function test_status_revokes_old_sessions_even_after_reactivation(): void
    {
        $client = Client::factory()->registered()->create();
        $login = ['email' => $client->email, 'password' => 'Example7'];
        $this->postJson(self::AUTH.'login', $login)->assertOk();
        $status = app(SetClientStatusAction::class);
        $suspended = $status->execute($client, ClientStatus::Suspended);
        $this->postJson(self::AUTH.'login', $login)->assertJsonValidationErrors('email');
        $this->postJson(self::AUTH.'register', $client->only(['phone', 'email', 'name']))->assertOk();
        Mail::assertNothingSent();
        $status->execute($suspended, ClientStatus::Active);
        Auth::forgetGuards();
        $this->getJson(self::AUTH.'me')->assertUnauthorized();
        $this->postJson(self::AUTH.'login', $login)->assertOk();
    }

    public function test_profile_edit_and_email_change_require_session_password_and_verification(): void
    {
        $client = Client::factory()->registered()->create();
        $this->postJson(self::AUTH.'login', ['email' => $client->email, 'password' => 'Example7'])->assertOk();
        $profile = ['name' => 'Updated', 'phone' => $client->phone, 'email' => $client->email];
        $this->putJson(self::AUTH.'me', $profile + ['status' => 0, 'clientId' => 1])->assertJsonValidationErrors(['status', 'clientId']);
        $this->putJson(self::AUTH.'me', $profile)->assertOk()->assertJsonPath('data.name', 'Updated');
        $changed = ['email' => 'new@example.com'] + $profile;
        $this->putJson(self::AUTH.'me', $changed)->assertJsonValidationErrors('currentPassword');
        $this->putJson(self::AUTH.'me', $changed + ['currentPassword' => 'Example7'])->assertOk()
            ->assertJsonPath('data.email', $client->email)->assertJsonPath('message', __('clients.email_pending'));
        $otp = Mail::sent(ClientVerificationCode::class)->sole()->code;
        $payload = ['email' => $changed['email'], 'otp' => $otp];
        $this->postJson(self::AUTH.'verify-email-change', $payload)->assertOk()->assertJsonPath('data.email', $changed['email']);
        $this->postJson(self::AUTH.'verify-email-change', $payload)->assertJsonValidationErrors('otp');
        $this->getJson(self::AUTH.'me')->assertOk()->assertJsonPath('data.email', $changed['email']);
        $this->assertSame($changed['email'], $client->fresh()->email);
    }

    public function test_temporary_contact_invalidates_an_earlier_registration_even_after_deletion(): void
    {
        $this->postJson(self::AUTH.'register', self::CONTACT)->assertOk();
        $otp = Mail::sent(ClientVerificationCode::class)->sole()->code;
        $this->signIn(['create_clients', 'delete_clients']);
        $id = $this->postJson('/api/admin/clients', ['name' => 'New', 'phone' => self::CONTACT['phone']])->assertCreated()->json('data.id');
        $this->deleteJson('/api/admin/clients/'.$id)->assertNoContent();
        $this->postJson(self::AUTH.'verify-email', ['email' => self::CONTACT['email'], 'otp' => $otp] + self::PASSWORD)->assertJsonValidationErrors('otp');
        $this->assertSame(0, Client::count());
    }

    public function test_registration_rechecks_unique_fields_and_generic_response_when_details_are_taken(): void
    {
        $response = $this->postJson(self::AUTH.'register', self::CONTACT)->assertOk();
        $otp = Mail::sent(ClientVerificationCode::class)->sole()->code;
        Client::factory()->create(['phone' => '+201012345678']);
        $this->postJson(self::AUTH.'verify-email', ['email' => self::CONTACT['email'], 'otp' => $otp] + self::PASSWORD)->assertJsonValidationErrors('otp');
        $this->postJson(self::AUTH.'register',self::CONTACT)->assertExactJson($response->json());
        Mail::assertSent(ClientVerificationCode::class,1);
        $this->assertFalse(Client::sole()->hasAccount());
    }
}
