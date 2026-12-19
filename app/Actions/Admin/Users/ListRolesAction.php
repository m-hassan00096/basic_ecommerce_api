<?php

namespace App\Actions\Admin\Users;

use App\Services\Admin\Users\StaffAccess;
use Illuminate\Database\Eloquent\Collection;

final class ListRolesAction
{
    public function execute(): Collection
    {
        return StaffAccess::roles()->orderBy('name')->get(['id', 'name', 'alias_name']);
    }
}
