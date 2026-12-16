<?php

namespace App\Services\Admin\Auth;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class PasswordResetCodes
{
    private const MAX_ATTEMPTS = 5;

    /**
     * Call with the user row locked.
     *
     * @return array{code: string, digest: string}|null
     */
    public function issue(User $staff): ?array
    {
        $current = $this->forStaff($staff)->lockForUpdate()->first();
        $sentAt = now()->startOfSecond();

        if ($current && Carbon::parse($current->sent_at)->addMinute()->gt($sentAt)) {
            return null;
        }

        do {
            $code = sprintf('%06d', random_int(0, 999999));
        } while ($current && hash_equals($current->code_digest, $this->digest($staff, $current->sent_at, $code)));

        $digest = $this->digest($staff, $sentAt->toDateTimeString(), $code);
        DB::table('admin_password_reset_otps')->updateOrInsert(['user_id' => $staff->id], [
            'code_digest' => $digest,
            'sent_at' => $sentAt,
            'expires_at' => $sentAt->copy()->addMinutes(5),
            'failed_attempts' => 0,
        ]);

        return compact('code', 'digest');
    }

    /** The caller must commit failed attempts and save the password in the same transaction on success. */
    public function verify(User $staff, string $code): bool
    {
        $current = $this->forStaff($staff)->lockForUpdate()->first();

        if (! $current) {
            return false;
        }

        if (Carbon::parse($current->expires_at)->lte(now()) || $current->failed_attempts >= self::MAX_ATTEMPTS) {
            $this->invalidate($staff);

            return false;
        }

        if (hash_equals($current->code_digest, $this->digest($staff, $current->sent_at, $code))) {
            return true;
        }

        if ($current->failed_attempts + 1 >= self::MAX_ATTEMPTS) {
            $this->invalidate($staff);
        } else {
            $this->forStaff($staff)->increment('failed_attempts');
        }

        return false;
    }

    public function invalidate(User $staff, ?string $digest = null): void
    {
        $query = $this->forStaff($staff);
        if ($digest !== null) {
            $query->where('code_digest', $digest);
        }

        $query->delete();
    }

    private function forStaff(User $staff): Builder
    {
        return DB::table('admin_password_reset_otps')->where('user_id', $staff->id);
    }

    private function digest(User $staff, string $sentAt, string $code): string
    {
        return hash_hmac('sha256', "staff-password-reset|{$staff->id}|{$staff->email}|{$sentAt}|{$code}", app('encrypter')->getKey());
    }
}
