<?php

namespace App\Actions\Admin\Auth;

use App\Models\User;
use App\Services\Admin\Auth\PasswordResetCodes;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

final class ResetPasswordAction
{
    public function __construct(
        private readonly PasswordResetCodes $codes,
        private readonly LogoutAction $logout,
    ) {}

    /** @param array{email: string, otp: string, password: string} $data */
    public function execute(array $data, ?Session $session): void
    {
        $staffId = DB::transaction(function () use ($data): ?int {
            $staff = User::where('email', $data['email'])->lockForUpdate()->first();

            if (! $staff?->isActiveStaff() || ! $this->codes->verify($staff, $data['otp'])) {
                return null;
            }

            // Saving the password also invalidates the locked code and all sessions.
            $staff->update(['password' => Hash::make($data['password'])]);

            return $staff->id;
        }, 3);

        // Throw after committing so an incorrect attempt cannot roll back its counter.
        if ($staffId === null) {
            throw ValidationException::withMessages(['otp' => [__('recovery.invalid')]]);
        }

        if ($session && Auth::guard('web')->id() === $staffId) {
            $this->logout->execute($session);
        }
    }
}
