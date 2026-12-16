<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

final class DashboardSessionTest extends TestCase
{
    use RefreshDatabase;

    private const ORIGIN = 'http://localhost:5173';

    private const LOGIN = '/api/admin/auth/login';

    protected function setUp(): void
    {
        parent::setUp();
        config(['sanctum.stateful' => ['localhost:5173'], 'cors.allowed_origins' => [self::ORIGIN]]);
    }

    public function test_login_rotates_the_session_and_returns_a_single_role_without_credentials(): void
    {
        $this->seed(RoleSeeder::class);
        $staff = User::factory()->create(['password' => 'Example7'])->assignRole('employee');
        $this->withSession(['existing' => true]);
        $before = session()->getId();

        $this->withHeader('Origin', self::ORIGIN)->postJson(self::LOGIN, [
            'email' => strtoupper($staff->email), 'password' => 'Example7',
        ])->assertOk()->assertHeader('Access-Control-Allow-Origin', self::ORIGIN)
            ->assertHeader('Access-Control-Allow-Credentials', 'true')
            ->assertJsonPath('data.id', $staff->id)
            ->assertJsonPath('data.role.name', 'employee')
            ->assertJsonPath('data.permissions', [])
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.token')
            ->assertCookie(config('session.cookie'));

        $this->assertAuthenticatedAs($staff, 'web');
        $this->assertNotSame($before, session()->getId());
        $this->assertDatabaseEmpty('personal_access_tokens');
    }

    public function test_validation_rejects_missing_credentials(): void
    {
        $this->withHeader('Origin', self::ORIGIN)->postJson(self::LOGIN, [])
            ->assertUnprocessable()->assertJsonValidationErrors(['email', 'password'])
            ->assertJsonPath('success', false);
        $this->assertGuest('web');
    }

    public function test_unknown_disabled_unassigned_and_invalid_credentials_have_the_same_failure(): void
    {
        $this->seed(RoleSeeder::class);
        $disabled = User::factory()->inactive()->create(['password' => 'Example7'])->assignRole('employee');
        $enabled = User::factory()->create(['password' => 'Example7'])->assignRole('admin');
        $unassigned = User::factory()->create(['password' => 'Example7']);
        $this->withHeader('Origin', self::ORIGIN);

        foreach ([
            ['unknown@example.com', 'Example7'], [$disabled->email, 'Example7'],
            [$enabled->email, 'Wrong123'], [$unassigned->email, 'Example7'],
        ] as [$email, $password]) {
            $this->postJson(self::LOGIN, compact('email', 'password'))->assertUnprocessable()
                ->assertExactJson([
                    'success' => false, 'message' => __('api.errors.422'),
                    'errors' => ['email' => [__('auth.failed')]],
                ]);
            $this->assertGuest('web');
        }
    }

    public function test_login_throttling_preserves_retry_after_and_cannot_be_reset_by_email_case(): void
    {
        $this->withHeader('Origin', self::ORIGIN);
        $input = ['email' => 'staff@example.com', 'password' => 'Example7'];
        for ($i = 0; $i < 5; $i++) {
            $this->postJson(self::LOGIN, $input)->assertUnprocessable();
        }

        $input['email'] = strtoupper($input['email']);
        $this->postJson(self::LOGIN, $input)->assertTooManyRequests()
            ->assertHeader('Retry-After')->assertJsonPath('message', __('api.errors.429'));
    }

    public function test_login_requires_a_stateful_frontend(): void
    {
        $this->withHeader('Origin', 'https://untrusted.example')->postJson(self::LOGIN, [])
            ->assertBadRequest()->assertHeader('Access-Control-Allow-Origin', self::ORIGIN);
        $this->assertGuest('web');
    }

    public function test_unlisted_origin_is_excluded_when_multiple_origins_are_configured(): void
    {
        config(['cors.allowed_origins' => [self::ORIGIN, 'http://localhost:3000']]);

        $this->withHeader('Origin', 'https://untrusted.example')->postJson(self::LOGIN, [])
            ->assertBadRequest()->assertHeaderMissing('Access-Control-Allow-Origin');
        $this->assertGuest('web');
    }

    public function test_logout_ends_the_current_session_and_returns_an_empty_body(): void
    {
        $this->seed(RoleSeeder::class);
        $staff = User::factory()->create()->assignRole('admin');
        $this->withSession(['existing' => true]);
        $this->actingAs($staff, 'web')->withHeader('Origin', self::ORIGIN)
            ->postJson('/api/admin/auth/logout')->assertNoContent()->assertSessionMissing('existing');
        $this->assertGuest('web');
        Auth::forgetGuards();
        $this->getJson('/api/admin/auth/me')->assertUnauthorized();
    }
}
