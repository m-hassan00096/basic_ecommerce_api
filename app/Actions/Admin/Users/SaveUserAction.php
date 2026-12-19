<?php

namespace App\Actions\Admin\Users;

use App\Enums\UserStatus;
use App\Models\User;
use App\Services\Admin\Users\StaffAccess;
use App\Services\Admin\Users\StaffAvatar;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Throwable;

final class SaveUserAction
{
    public function __construct(
        private readonly StaffAccess $access,
        private readonly StaffAvatar $avatars,
    ) {}

    public function execute(User $actor, array $data, ?User $target = null): User
    {
        $password = $target ? null : Hash::make($data['password']);
        $avatar = isset($data['avatar']) ? $this->avatars->store($data['avatar']) : null;

        try {
            return DB::transaction(function () use ($actor, $target, $data, $avatar, $password): User {
                $operator = $this->access->lockActor($actor, $target ? 'update_users' : 'create_users');
                $staff = $target ? $this->access->lockTarget($operator, $target) : new User;
                $role = $this->access->roleForWrite($operator, $staff, (int) $data['roleId']);
                $replaceRole = ! $staff->exists || ! $staff->hasRole($role);
                $oldAvatar = $staff->avatar;

                $staff->name = $data['name'];
                $staff->email = $data['email'];
                if (! $target) {
                    $staff->password = $password;
                    $staff->status = UserStatus::from((int) $data['status']);
                }

                if ($avatar !== null) {
                    $staff->avatar = $avatar;
                }

                $staff->save();
                if ($replaceRole) {
                    $staff->syncRoles([$role]);
                }

                if ($avatar !== null && $oldAvatar !== null) {
                    DB::afterCommit(fn () => $this->avatars->discard($oldAvatar));
                }

                return $staff->load('roles');
            }, 3);
        } catch (Throwable $exception) {
            $this->avatars->discard($avatar);

            if ($exception instanceof UniqueConstraintViolationException &&
                User::where('email', $data['email'])->when($target, fn ($query) => $query->whereKeyNot($target->id))->exists()) {
                throw ValidationException::withMessages(['email' => [__('validation.unique', ['attribute' => 'email'])]]);
            }

            throw $exception;
        }
    }
}
