<?php

namespace App\Http\Resources\Admin\Users;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

final class UserResource extends UserListResource
{
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'avatarUrl' => $this->avatar ? Storage::disk('public')->url($this->avatar) : null,
        ];
    }
}
