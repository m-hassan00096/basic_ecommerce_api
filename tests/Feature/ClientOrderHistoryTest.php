<?php

namespace Tests\Feature;

use App\Actions\Clients\DeleteClientAction;
use App\Models\Client;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class ClientOrderHistoryTest extends TestCase
{
    use DatabaseMigrations;

    public function test_even_historical_orders_block_deletion_while_guest_rows_do_not(): void
    {
        // Temporary contract fixture until the orders module supplies the actual schema.
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('client_id')->nullable();
            $table->softDeletes();
        });
        try {
            $client = Client::factory()->registered()->create();
            DB::table('orders')->insert(['client_id' => $client->id, 'deleted_at' => now()]);
            DB::table('orders')->insert(['client_id' => null]);
            $action = app(DeleteClientAction::class);
            $other = Client::factory()->create();
            $action->execute($other);
            $this->assertSoftDeleted($other);
            try {
                $action->execute($client);
                $this->fail('A client with an order was deleted.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('client', $exception->errors());
            }
            $this->assertNotSoftDeleted($client);
            $this->assertDatabaseCount('orders', 2);
        } finally {
            Schema::drop('orders');
        }
    }
}
