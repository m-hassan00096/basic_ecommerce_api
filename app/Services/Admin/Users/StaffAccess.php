<?php

namespace App\Services\Admin\Users;

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

final class StaffAccess
{
    public static function roles(): Builder
    {
        return Role::query()->where('guard_name', 'web')->whereIn('name', User::STAFF_ROLES);
    }

    public static function roleRule(): Exists
    {
        return Rule::exists(Role::class, 'id')->where('guard_name', 'web')->whereIn('name', User::STAFF_ROLES);
    }

    /** Lock the same seeded role before reading staff in every management transaction. */
    public function lockActor(User $actor, string $ability): User
    {
        self::roles()->where('name', 'admin')->lockForUpdate()->firstOrFail();
        $current = $this->lockedUser($actor);

        if (! $current->isActiveStaff() || ! $current->can($ability)) {
            throw new AuthorizationException;
        }

        return $current;
    }

    public function lockTarget(User $actor, User $target): User
    {
        $current = $actor->is($target) ? $actor : $this->lockedUser($target);

        if ($current->hasRole('admin') && ! $actor->hasRole('admin')) {
            throw new AuthorizationException;
        }

        return $current;
    }

    public function roleForWrite(User $actor, User $target, int $roleId): Role
    {
        $role = self::roles()->findOrFail($roleId);

        if ($target->exists && $target->hasRole($role)) {
            return $role;
        }

        if (! $actor->can('assign_user_roles') || ($role->name === 'admin' && ! $actor->hasRole('admin'))) {
            throw new AuthorizationException;
        }

        if ($target->exists && $role->name !== 'admin') {
            $this->ensureAnotherAdmin($target, 'roleId');
        }

        return $role;
    }

    public function ensureAnotherAdmin(User $target, string $field): void
    {
        if ($target->status !== UserStatus::Active || ! $target->hasRole('admin')) {
            return;
        }

        $otherExists = User::query()->whereKeyNot($target->id)->where('status', UserStatus::Active)
            ->role('admin', 'web')->exists();

        if (! $otherExists) {
            throw ValidationException::withMessages([$field => [__('users.last_admin')]]);
        }
    }

    private function lockedUser(User $user): User
    {
        return User::with('roles')->lockForUpdate()->findOrFail($user->id);
    }
}
