<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Services\Clients\ClientEligibility;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ClientManagementTest extends UserManagementTestCase
{
    private const URL = '/api/admin/clients';

    public function test_staff_need_individual_permissions_and_contacts_need_no_credentials(): void
    {
        $form = ['name' => 'Mona', 'phone' => '٠١٠ ١٢٣٤ ٥٦٧٨'];
        $this->getJson(self::URL)->assertUnauthorized();
        $this->signIn();
        $this->getJson(self::URL)->assertForbidden();
        $this->postJson(self::URL, $form)->assertForbidden();
        $this->signIn(['create_clients']);
        $id = $this->postJson(self::URL, $form)->assertCreated()->assertJsonPath('data.hasAccount', false)
            ->assertJsonPath('data.status', 1)->assertJsonPath('data.phone', '+201012345678')->json('data.id');
        $this->assertDatabaseHas('clients', ['id' => $id, 'password' => null, 'email' => null]);
        $this->postJson(self::URL, ['name' => 'Same name', 'phone' => '01112345678'])->assertCreated();
        $this->getJson(self::URL.'/'.$id)->assertForbidden();
        $this->deleteJson(self::URL.'/'.$id)->assertForbidden();
        $this->putJson(self::URL.'/'.$id, $form)->assertForbidden();
        $this->patchJson(self::URL.'/'.$id.'/status', ['status' => 0])->assertForbidden();
        $this->postJson(self::URL, ['phone' => '00201012345678'] + $form)->assertJsonValidationErrors('phone');
    }

    public function test_editing_rejects_credentials_status_and_duplicate_email(): void
    {
        $this->signIn(['view_clients', 'create_clients', 'update_clients']);
        $form = ['name' => 'A', 'email' => 'Mona@EXAMPLE.COM', 'phone' => '01012345678'];
        $id = $this->postJson(self::URL, $form)->assertCreated()->assertJsonPath('data.email', 'mona@example.com')->json('data.id');
        $url = self::URL.'/'.$id;
        $this->getJson($url)->assertOk()->assertJsonMissingPath('data.password');
        $this->patchJson($url, $form)->assertStatus(405);
        $this->putJson($url, ['name' => 'New'] + $form)->assertOk()->assertJsonPath('data.name', 'New');
        $this->putJson($url, $form + ['password' => 'Example7', 'status' => 0])->assertJsonValidationErrors(['password', 'status']);
        $this->postJson(self::URL, ['email' => 'mona@example.com', 'phone' => '01112345678'] + $form)->assertJsonValidationErrors('email');
        $this->postJson(self::URL, ['phone' => 'bad'] + $form)->assertJsonValidationErrors('phone');
        $this->assertDatabaseHas('clients', ['id' => $id, 'status' => 1, 'password' => null]);
    }

    public function test_grouped_search_with_status_zero_pagination_and_bounded_queries(): void
    {
        $this->signIn(['view_clients']);
        $target = Client::factory()->create(['name' => 'Sam One', 'phone' => '+201012345678', 'email' => 'abc@example.com', 'status' => 0]);
        Client::factory()->create(['name' => 'Sam Two', 'phone' => '+201012345679', 'email' => 'abc2@example.com']);
        foreach (['sAM', '010 1234', '3456', 'AbC', 'example.com'] as $search) {
            $response = $this->getJson(self::URL.'?filter[status]=0&filter[search]='.urlencode($search))
                ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $target->id);
            $this->assertEqualsCanonicalizing(['id', 'name', 'email', 'phone', 'status'], array_keys($response->json('data.0')));
        }
        $this->getJson(self::URL.'?filter[search]=%25')->assertJsonPath('meta.total', 0);
        $this->getJson(self::URL.'?filter[status]=3&perPage=101')->assertJsonValidationErrors(['filter.status', 'perPage']);
        Client::factory()->count(24)->create();
        DB::enableQueryLog();
        $this->getJson(self::URL.'?perPage=1&page=2')->assertJsonPath('meta.total', 26)->assertJsonCount(1, 'data');
        $small = count(DB::getQueryLog());
        DB::flushQueryLog();
        $this->getJson(self::URL)->assertJsonCount(20, 'data');
        $this->assertLessThanOrEqual($small, count(DB::getQueryLog()));
        DB::disableQueryLog();
    }

    public function test_suspension_blocks_phone_reuse_and_guest_checkout_until_reactivated(): void
    {
        $this->signIn(['change_client_status', 'update_clients', 'delete_clients']);
        $client = Client::factory()->create(['phone' => '+201012345678']);
        $url = self::URL.'/'.$client->id;
        $this->patchJson($url.'/status', ['status' => 0])->assertOk()->assertJsonPath('data.status', 0);
        $this->deleteJson($url)->assertJsonValidationErrors('status');
        $this->putJson($url, ['name' => 'New', 'phone' => '01112345678'])->assertJsonValidationErrors('phone');
        $eligibility = app(ClientEligibility::class);
        foreach (['010-1234-5678', '1012345678', '+20 (0)10 12345678', '201012345678', '+20 10 12345678', '٠٠٢٠١٠١٢٣٤٥٦٧٨'] as $phone) {
            try {
                DB::transaction(fn () => $eligibility->checkGuestPhone($phone));
                $this->fail('Suspended number was accepted.');
            } catch (ValidationException $exception) {
                $this->assertSame(['phone' => [__('clients.checkout')]], $exception->errors());
            }
        }
        $this->patchJson($url.'/status', ['status' => 1])->assertOk();
        $eligibility->checkGuestPhone('01012345678');
        $eligibility->checkGuestPhone('01112345678');
        $this->assertDatabaseCount('clients', 1);
    }

    public function test_soft_delete_frees_details_and_does_not_restore_credentials_or_addresses(): void
    {
        $this->signIn(['view_clients', 'delete_clients', 'create_clients']);
        $client = Client::factory()->registered()->create();
        $client->addresses()->create(['governorate' => 'Cairo', 'city' => 'Cairo', 'address' => 'Old']);
        $url = self::URL.'/'.$client->id;
        $this->deleteJson($url)->assertNoContent();
        $this->assertSoftDeleted($client);
        $this->getJson($url)->assertNotFound();
        $this->getJson($url.'/addresses')->assertNotFound();
        $this->getJson(self::URL)->assertJsonPath('meta.total', 0);
        $fresh = $this->postJson(self::URL, $client->only(['email', 'phone', 'name']))->assertCreated()
            ->assertJsonPath('data.hasAccount', false)->json('data.id');
        $this->assertNotSame($client->id, $fresh);
        $this->getJson(self::URL.'/'.$fresh.'/addresses')->assertJsonCount(0, 'data');
    }

    public function test_live_key_blocks_duplicate_phones_at_database_level_even_if_suspended(): void
    {
        $client = Client::factory()->create(['status' => 0]);
        $this->expectException(UniqueConstraintViolationException::class);
        Client::factory()->create(['phone' => $client->phone]);
    }
}
