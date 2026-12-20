<?php

namespace App\Actions\Clients;

use App\Enums\ClientStatus;
use App\Enums\HttpStatusCodeEnum;
use App\Models\Client;
use App\Services\Clients\ClientChallenges;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

final class SaveClientAction
{
    public function __construct(private readonly SendClientCodeAction $sendCode, private readonly ClientChallenges $codes) {}

    public function execute(array $data, ?Client $target = null, bool $selfService = false): Client
    {
        try {
            [$client, $pending] = DB::transaction(function () use ($data, $target, $selfService): array {
                $client = $target?->locked() ?? new Client;
                if (! $target) {
                    $client->status = ClientStatus::from((int) ($data['status'] ?? 1));
                }

                if ($target && $client->status === ClientStatus::Suspended && $data['phone'] !== $client->phone) {
                    throw ValidationException::withMessages(['phone' => [__('clients.suspended')]]);
                }

                $client->name = $data['name'];
                $client->phone = $data['phone'];
                $email = $data['email'] ?? $client->email;
                $pending = $client->hasAccount() && $email !== $client->email;
                if ($pending) {
                    abort_unless($client->canSignIn(), HttpStatusCodeEnum::FORBIDDEN->value);
                    if ($selfService && ! Hash::check($data['currentPassword'] ?? '', $client->password)) {
                        throw ValidationException::withMessages(['currentPassword' => [__('recovery.current')]]);
                    }
                } elseif (array_key_exists('email', $data)) {
                    $client->email = $data['email'];
                }

                if ($target && ! $client->hasAccount() && $client->isDirty(['phone', 'email'])) {
                    $client->revokeAccess();
                }

                $client->save();
                if ($client->wasRecentlyCreated || $client->wasChanged(['email', 'phone'])) {
                    $this->codes->discardRegistrationsFor($client);
                }

                return [$client, $pending];
            }, 3);
        } catch (UniqueConstraintViolationException) {
            $field = Client::where('phone', $data['phone'])->when($target, fn ($q) => $q->whereKeyNot($target->id))->exists() ? 'phone' : 'email';
            throw ValidationException::withMessages([$field => [__('clients.duplicate')]]);
        }

        if ($pending) {
            $this->sendCode->emailChange($client, $data['email']);
        }

        return $client;
    }
}
