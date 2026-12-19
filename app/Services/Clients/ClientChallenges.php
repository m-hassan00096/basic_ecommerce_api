<?php

namespace App\Services\Clients;

use App\Enums\ClientOtpPurpose;
use App\Models\Client;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

final class ClientChallenges
{
    public function find(ClientOtpPurpose $purpose, string $email): ?stdClass
    {
        return $this->rows()->where('purpose', $purpose->value)->where('email', $email)->lockForUpdate()->first();
    }

    /** Run under the recipient lock. A pending invitation remains bound to its original client. */
    public function issue(ClientOtpPurpose $purpose, string $email, ?int $clientId, array $contact): ?array
    {
        $existing = $this->find($purpose, $email);
        $now = now()->startOfSecond();
        if ($existing && Carbon::parse($existing->expires_at)->gt($now) &&
            ($existing->client_id !== $clientId || Carbon::parse($existing->sent_at)->addMinute()->gt($now))) {
            return null;
        }

        if ($clientId !== null) {
            $this->rows()->where('client_id', $clientId)->where('purpose', $purpose->value)->delete();
        }
        if ($existing) {
            $this->rows()->where('id', $existing->id)->delete();
        }

        do {
            $code = sprintf('%06d', random_int(0, 999999));
        } while ($existing && $this->matches($existing, $code));

        $row = (object) [
            'purpose' => $purpose->value, 'email' => $email, 'client_id' => $clientId,
            'name' => $contact['name'] ?? null, 'phone' => $contact['phone'] ?? null,
            'sent_at' => $now->toDateTimeString(), 'expires_at' => $now->copy()->addMinutes(5),
        ];
        $digest = $this->digest($row, $code);
        $this->rows()->insert((array) $row + ['code_digest' => $digest]);

        return compact('code', 'digest');
    }

    /** Commit failed attempts too. A successful write and code removal must be atomic. */
    public function consume(ClientOtpPurpose $purpose, array $data, Closure $write, ?int $owner = null): Client
    {
        try {
            $client = DB::transaction(function () use ($purpose, $data, $write, $owner): ?Client {
                $row = $this->find($purpose, $data['email']);
                if (! $row || ($owner !== null && $row->client_id !== $owner)) {
                    return null;
                }

                $challenge = $this->rows()->where('id', $row->id);
                if (Carbon::parse($row->expires_at)->lte(now())) {
                    $challenge->delete();

                    return null;
                }

                if (! $this->matches($row, $data['otp'])) {
                    if ($row->failed_attempts >= 4) {
                        $challenge->delete();
                    } else {
                        $challenge->increment('failed_attempts');
                    }

                    return null;
                }

                $challenge->delete();

                return $write($row);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            $client = null;
        }

        if (! $client) {
            throw ValidationException::withMessages(['otp' => [__('clients.invalid')]]);
        }

        return $client;
    }

    /** Invalidate earlier registration requests when a live identity takes either identifier. */
    public function discardRegistrationsFor(Client $client): void
    {
        $this->rows()->where('purpose', ClientOtpPurpose::Registration->value)
            ->where(function (Builder $query) use ($client): void {
                $query->where('phone', $client->phone);
                if ($client->email !== null) {
                    $query->orWhere('email', $client->email);
                }
            })->delete();
    }

    public function discard(string $digest): void
    {
        $this->rows()->where('code_digest', $digest)->delete();
    }

    private function rows(): Builder
    {
        return DB::table('client_otp_challenges');
    }

    private function matches(stdClass $row, string $code): bool
    {
        return hash_equals($row->code_digest, $this->digest($row, $code));
    }

    private function digest(stdClass $row, string $code): string
    {
        $input = json_encode([$row->purpose, $row->email, $row->client_id, $row->sent_at, $code], JSON_THROW_ON_ERROR);

        return hash_hmac('sha256', $input, app('encrypter')->getKey());
    }
}
