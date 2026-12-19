<?php

namespace App\Http\Resources\Admin\Users;

use App\Http\Resources\Admin\AccessLabelResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class UserListResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $role = $this->roles->first();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'status' => $this->status->value,
            'role' => $role ? new AccessLabelResource($role) : null,
        ];
    }
}
