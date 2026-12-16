<?php

namespace App\Actions\Admin\Auth;

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

final class LoginAction
{
    /** @param array{email: string, password: string} $credentials */
    public function execute(array $credentials): User
    {
        $guard = Auth::guard('web');
        $authenticated = $guard->attemptWhen(
            $credentials,
            fn (User $staff): bool => $staff->status === UserStatus::Active && $staff->roles->count() === 1,
        );

        if (! $authenticated) {
            throw ValidationException::withMessages(['email' => [__('auth.failed')]]);
        }

        return $guard->user()->loadMissing(['roles.permissions', 'permissions']);
    }
}
