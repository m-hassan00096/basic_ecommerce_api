<?php

namespace App\Http\Resources\Admin\Auth;

use App\Http\Resources\Admin\AccessLabelResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/** @mixin User */
final class LoggedInUserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'status' => $this->status->value,
            'avatarUrl' => $this->avatar ? Storage::disk('public')->url($this->avatar) : null,
            'role' => new AccessLabelResource($this->roles->sole()),
            'permissions' => AccessLabelResource::collection($this->getAllPermissions()),
        ];
    }
}
