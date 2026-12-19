<?php

namespace App\Models;

use App\Enums\UserStatus;
use App\Services\Admin\Auth\PasswordResetCodes;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    public const STAFF_ROLES = ['admin', 'employee'];

    protected $guard_name = 'web';

    protected $fillable = ['name', 'email', 'password', 'avatar'];

    protected $hidden = ['password', 'remember_token'];

    protected static function booted(): void
    {
        static::updated(function (User $staff): void {
            $revoke = $staff->wasChanged('password')
                || ($staff->wasChanged('status') && $staff->status === UserStatus::Inactive);

            if ($revoke || $staff->wasChanged('email')) {
                app(PasswordResetCodes::class)->invalidate($staff);
            }

            if ($revoke) {
                DB::table(config('session.table', 'sessions'))->where('user_id', $staff->id)->delete();
                $staff->tokens()->delete();
            }
        });
    }

    public function isActiveStaff(): bool
    {
        return $this->status === UserStatus::Active
            && $this->roles->count() === 1
            && $this->hasRole(self::STAFF_ROLES, 'web');
    }

    protected function email(): Attribute
    {
        return Attribute::make(set: fn (string $email): string => Str::lower(trim($email)));
    }

    protected function casts(): array
    {
        return [
            'status' => UserStatus::class,
            'password' => 'hashed',
        ];
    }
}
