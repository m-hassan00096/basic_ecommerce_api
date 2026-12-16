<?php

namespace App\Actions\Admin\Auth;

use App\Models\User;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

final class ChangePasswordAction
{
    /** @param array{currentPassword: string, password: string} $data */
    public function execute(User $staff, array $data, Session $session): void
    {
        $updated = DB::transaction(function () use ($staff, $data): User {
            $locked = User::lockForUpdate()->findOrFail($staff->id);

            if (! $locked->isActiveStaff() || ! Hash::check($data['currentPassword'], $locked->getAuthPassword())) {
                throw ValidationException::withMessages(['currentPassword' => [__('recovery.current')]]);
            }

            $locked->update(['password' => Hash::make($data['password'])]);

            return $locked;
        }, 3);

        Auth::guard('web')->setUser($updated);
        $session->regenerate(true);
    }
}
