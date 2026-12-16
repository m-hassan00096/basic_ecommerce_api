<?php

namespace App\Actions\Admin\Auth;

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
            fn (User $staff): bool => $staff->isActiveStaff(),
        );

        if (! $authenticated) {
            throw ValidationException::withMessages(['email' => [__('auth.failed')]]);
        }

        $guard->getSession()->put('password_hash_web', $guard->hashPasswordForCookie($guard->user()->getAuthPassword()));

        return $guard->user()->loadMissing(['roles.permissions', 'permissions']);
    }
}
