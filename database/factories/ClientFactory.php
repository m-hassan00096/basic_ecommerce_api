<?php

namespace Database\Factories;

use App\Enums\ClientStatus;
use App\Models\Client;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/** @extends Factory<Client> */
final class ClientFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'phone' => fake()->unique()->numerify('+2010########'),
            'email' => fake()->unique()->safeEmail(),
            'status' => ClientStatus::Active,
        ];
    }

    public function registered(): self
    {
        return $this->state(fn () => ['password' => Hash::make('Example7'), 'email_verified_at' => now()]);
    }
}
