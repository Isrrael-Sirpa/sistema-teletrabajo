<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $role = Role::query()
            ->where('name', RoleName::KARDEX_HEAD->value)
            ->where('guard_name', 'web')
            ->first();
        $permission = Permission::query()
            ->where('name', PermissionName::DELEGATIONS_MANAGE_UNIT->value)
            ->where('guard_name', 'web')
            ->first();

        if ($role && $permission) {
            $role->givePermissionTo($permission);
        }
    }

    public function down(): void
    {
        $role = Role::query()
            ->where('name', RoleName::KARDEX_HEAD->value)
            ->where('guard_name', 'web')
            ->first();
        $permission = Permission::query()
            ->where('name', PermissionName::DELEGATIONS_MANAGE_UNIT->value)
            ->where('guard_name', 'web')
            ->first();

        if ($role && $permission) {
            $role->revokePermissionTo($permission);
        }
    }
};
