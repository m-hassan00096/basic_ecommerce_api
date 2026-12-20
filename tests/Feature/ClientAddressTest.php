<?php

namespace Tests\Feature;

use App\Actions\Clients\SaveAddressAction;
use App\Models\Client;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class ClientAddressTest extends UserManagementTestCase
{
    private const BODY = ['city' => 'Maadi', 'governorate' => 'Cairo', 'address' => 'Street 9'];

    private const BOOK = '/api/storefront/addresses';

    public function test_admin_address_book_and_ownership(): void
    {
        $client = Client::factory()->create();
        $other = Client::factory()->create();
        $url = '/api/admin/clients/'.$client->id.'/addresses';
        $this->signIn(['view_clients']);
        $this->getJson($url)->assertOk();
        $this->postJson($url, self::BODY)->assertForbidden();
        $this->signIn(['manage_client_addresses']);
        $this->exerciseBook($url, '/api/admin/clients/'.$other->id.'/addresses');
    }

    public function test_storefront_book_scopes_every_operation_to_session_owner(): void
    {
        $this->getJson(self::BOOK)->assertUnauthorized();
        $client = Client::factory()->registered()->create();
        $other = Client::factory()->create();
        $foreign = app(SaveAddressAction::class)->execute($other, self::BODY);
        $this->postJson('/api/storefront/auth/login', ['email' => $client->email, 'password' => 'Example7'])->assertOk();
        $this->getJson(self::BOOK)->assertJsonCount(0, 'data');
        $this->putJson(self::BOOK.'/'.$foreign->id, self::BODY)->assertNotFound();
        $this->putJson(self::BOOK.'/'.$foreign->id.'/default')->assertNotFound();
        $this->deleteJson(self::BOOK.'/'.$foreign->id)->assertNotFound();
        $this->exerciseBook(self::BOOK);
        $this->assertTrue($foreign->fresh()->is_default);
    }

    private function exerciseBook(string $url, ?string $otherUrl = null): void
    {
        $this->postJson($url, [])->assertJsonValidationErrors(['city', 'governorate', 'address']);
        $this->postJson($url, self::BODY + ['clientId' => 123])->assertJsonValidationErrors('clientId');
        $first = $this->postJson($url, self::BODY + ['isDefault' => false])->assertCreated()
            ->assertJsonPath('data.isDefault', true)->assertJsonPath('data.notes', null)->json('data.id');
        $second = $this->postJson($url, self::BODY + ['notes' => 'Call'])->assertCreated()->assertJsonPath('data.isDefault', false)->json('data.id');
        if ($otherUrl) {
            $this->deleteJson($otherUrl.'/'.$first)->assertNotFound();
            $this->putJson($otherUrl.'/'.$second.'/default')->assertNotFound();
        }
        $this->putJson($url.'/'.$first, ['city' => 'New', 'isDefault' => false] + self::BODY)->assertOk()->assertJsonPath('data.city', 'New')->assertJsonPath('data.isDefault', true);
        $this->patchJson($url.'/'.$first, self::BODY)->assertStatus(405);
        for ($i = 0; $i < 2; $i++) {
            $this->putJson($url.'/'.$second.'/default')->assertOk()->assertJsonPath('data.isDefault', true);
        }
        $this->getJson($url)->assertJsonPath('data.0.id', $second)->assertJsonPath('data.1.isDefault', false);
        $this->deleteJson($url.'/'.$second)->assertNoContent();
        $this->getJson($url)->assertJsonPath('data.0.id', $first)->assertJsonPath('data.0.isDefault', true);
        $this->deleteJson($url.'/'.$first)->assertNoContent();
        $this->getJson($url)->assertJsonCount(0, 'data');
    }

    public function test_failed_default_change_rolls_back_and_database_rejects_two_defaults(): void
    {
        $client = Client::factory()->create();
        $save = app(SaveAddressAction::class);
        $first = $save->execute($client, self::BODY);
        $second = $save->execute($client, self::BODY);
        try {
            DB::transaction(function () use ($client, $save, $second): void {
                $save->execute($client, ['isDefault' => true], $second->id);
                throw new RuntimeException('rollback');
            });
        } catch (RuntimeException $e) {
            $this->assertSame('rollback', $e->getMessage());
        }
        $this->assertTrue($first->fresh()->is_default);
        $this->expectException(UniqueConstraintViolationException::class);
        $second->forceFill(['is_default' => true])->save();
    }
}
