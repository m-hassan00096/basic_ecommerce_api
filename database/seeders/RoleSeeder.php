<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleSeeder extends Seeder
{
    public function run(PermissionRegistrar $registrar): void
    {
        $registrar->forgetCachedPermissions();

        DB::transaction(function (): void {
            foreach (['admin' => 'Admin', 'employee' => 'Employee'] as $name => $label) {
                Role::query()->updateOrCreate(
                    ['name' => $name, 'guard_name' => 'web'],
                    ['alias_name' => $label],
                );
            }
        });

        $registrar->forgetCachedPermissions();
    }
}
