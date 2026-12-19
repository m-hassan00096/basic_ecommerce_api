<?php

namespace App\Actions\Clients;

use App\Enums\ClientOtpPurpose as Purpose;
use App\Enums\ClientStatus;
use App\Mail\ClientVerificationCode;
use App\Models\Client;
use App\Services\Clients\ClientChallenges;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

use function Illuminate\Support\defer;

final class SendClientCodeAction
{
    public function __construct(private readonly ClientChallenges $codes) {}

    public function register(array $data): void
    {
        defer(fn () => $this->send(Purpose::Registration, $data['email'], contact: $data));
    }

    public function recover(string $email): void
    {
        defer(fn () => $this->send(Purpose::Recovery, $email));
    }

    public function resend(array $data): void
    {
        defer(fn () => $this->send(Purpose::from($data['purpose']), $data['email'], resend: true));
    }

    public function invite(Client $client, string $email): void
    {
        $this->send(Purpose::Activation, $email, $client);
    }

    public function emailChange(Client $client, string $email): void
    {
        $this->send(Purpose::EmailChange, $email, $client);
    }

    private function send(Purpose $purpose, string $email, ?Client $target = null, array $contact = [], bool $resend = false): void
    {
        try {
            $issuance = DB::transaction(function () use ($purpose, $email, $target, $contact, $resend): ?array {
                if ($resend) {
                    $row = $this->codes->find($purpose, $email);
                    if (! $row || Carbon::parse($row->expires_at)->lte(now())) {
                        return null;
                    }
                    $contact = (array) $row;
                    $target = $row->client_id ? Client::lockForUpdate()->find($row->client_id) : null;
                }

                $recipient = $purpose === Purpose::Recovery
                    ? Client::where('email', $email)->lockForUpdate()->first()
                    : $target?->locked();

                $eligible = match ($purpose) {
                    Purpose::Registration => ! Client::where('phone', $contact['phone'])->orWhere('email', $email)->exists(),
                    Purpose::Recovery => $recipient?->canSignIn(),
                    Purpose::Activation => $recipient?->status === ClientStatus::Active && ! $recipient->hasAccount()
                        && ! Client::where('email', $email)->whereKeyNot($recipient->id)->exists(),
                    Purpose::EmailChange => $recipient?->canSignIn() && ! Client::where('email', $email)->exists(),
                };

                return $eligible ? $this->codes->issue($purpose, $email, $recipient?->id, $contact) : null;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            return;
        }

        if ($issuance) {
            try {
                Mail::mailer('smtp')->to($email)->send(new ClientVerificationCode($purpose, $issuance['code']));
            } catch (Throwable) {
                $this->codes->discard($issuance['digest']);
                Log::warning('Customer code delivery failed.');
            }
        }
    }
}
