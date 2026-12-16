<?php

namespace App\Actions\Admin\Auth;

use App\Mail\StaffPasswordResetCode;
use App\Models\User;
use App\Services\Admin\Auth\PasswordResetCodes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

use function Illuminate\Support\defer;

final class ForgotPasswordAction
{
    public function __construct(private readonly PasswordResetCodes $codes) {}

    public function execute(string $email): void
    {
        // Keep account lookup and SMTP off the public response path, without a queue.
        defer(fn () => $this->sendCode($email));
    }

    private function sendCode(string $email): void
    {
        $delivery = DB::transaction(function () use ($email): ?array {
            $staff = User::where('email', $email)->lockForUpdate()->first();

            if (! $staff?->isActiveStaff()) {
                return null;
            }

            $issuance = $this->codes->issue($staff);

            return $issuance ? [$staff, $issuance] : null;
        }, 3);

        if (! $delivery) {
            return;
        }

        [$staff, $issuance] = $delivery;

        try {
            Mail::mailer('smtp')->to($staff->email)->send(new StaffPasswordResetCode($issuance['code']));
        } catch (Throwable) {
            $this->codes->invalidate($staff, $issuance['digest']);
            Log::warning('Staff recovery email delivery failed.');
        }
    }
}
