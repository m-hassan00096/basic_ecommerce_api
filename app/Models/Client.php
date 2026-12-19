<?php

namespace App\Models;

use App\Enums\ClientStatus;
use App\Enums\HttpStatusCodeEnum;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\DB;

final class Client extends Authenticatable
{
    use HasFactory, SoftDeletes;

    protected $attributes = ['session_version' => 1, 'status' => 1];

    protected $fillable = ['name', 'phone', 'email'];

    protected $hidden = ['password', 'session_version', 'live_key'];

    protected function casts(): array
    {
        return [
            'status' => ClientStatus::class,
            'email_verified_at' => 'datetime',
            'session_version' => 'integer',
        ];
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(ClientAddress::class);
    }

    public function hasAccount(): bool
    {
        return $this->password !== null && $this->email !== null && $this->email_verified_at !== null;
    }

    public function canSignIn(): bool
    {
        return ! $this->trashed() && $this->status === ClientStatus::Active && $this->hasAccount();
    }

    public function revokeAccess(): void
    {
        $this->session_version++;
        DB::table('client_otp_challenges')->where('client_id', $this->id)->delete();
    }

    public function locked(): self
    {
        $current = self::lockForUpdate()->findOrFail($this->id);
        abort_unless($current->session_version === $this->session_version, HttpStatusCodeEnum::CONFLICT->value);

        return $current;
    }
}
