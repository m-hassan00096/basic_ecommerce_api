<?php

namespace App\Actions\Admin\Users;

use App\Enums\UserStatus;
use App\Models\User;
use App\Services\Admin\Users\StaffAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class UpdateUserStatusAction
{
    public function __construct(private readonly StaffAccess $access) {}

    public function execute(User $actor, User $target, UserStatus $status): User
    {
        return DB::transaction(function () use ($actor, $target, $status): User {
            $operator = $this->access->lockActor($actor, 'change_user_status');
            $staff = $this->access->lockTarget($operator, $target);
            if ($staff->status === $status) {
                return $staff;
            }

            if ($status === UserStatus::Inactive) {
                if ($operator->is($staff)) {
                    throw ValidationException::withMessages(['status' => [__('users.self_disable')]]);
                }

                $this->access->ensureAnotherAdmin($staff, 'status');
            }

            $staff->status = $status;
            $staff->save();

            return $staff;
        }, 3);
    }
}
