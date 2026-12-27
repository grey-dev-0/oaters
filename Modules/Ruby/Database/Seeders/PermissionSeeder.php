<?php

namespace Modules\Ruby\Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class PermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // firstOrCreate keeps the seeder re-runnable (idempotent) so tenants
        // can pick up newly added permissions without duplicate-key failures.
        $permissions = collect([
            ['name' => 'ruby', 'guard_name' => 'web'],
            ['name' => 'view-personnel', 'guard_name' => 'web'],
            ['name' => 'view-payroll', 'guard_name' => 'web'],
            ['name' => 'view-notices', 'guard_name' => 'web'],
            ['name' => 'view-leaves', 'guard_name' => 'web'],
            ['name' => 'view-attendance', 'guard_name' => 'web'],
            ['name' => 'view-recruitment', 'guard_name' => 'web'],
            ['name' => 'manage-attendance-settings', 'guard_name' => 'web'],
            ['name' => 'manage-notices', 'guard_name' => 'web'],
            ['name' => 'manage-leaves', 'guard_name' => 'web'],
            ['name' => 'manage-credentials', 'guard_name' => 'web'],
            ['name' => 'manage-payroll-components', 'guard_name' => 'web'],
        ])->map(fn ($permission) => Permission::firstOrCreate($permission));

        // Getting all roles involved with ruby module.
        $roles = Role::whereNotIn('name', ['supplier', 'customer'])->get();
        // Authorizing all involved roles to access ruby module.
        $permissions->first()->roles()->syncWithoutDetaching($roles);

        // Authorizing corresponding roles to their relevant permissions.
        // Authorizing corresponding roles to their relevant permissions. The
        // manage-payroll-components distribution is the inverse of every
        // previous manage permission (user decision, 2026-12-26): the
        // payroll-domain roles (general manager, financial manager,
        // accountant) hold it while the HR roles are excluded - the finance
        // rows' exclusion lists simply never mention it, and the HR rows,
        // which otherwise receive everything, exclude it explicitly.
        $rolePermissions = [
            'general-manager' => $permissions,
            'financial-manager' => $permissions->whereNotIn('name', ['view-recruitment', 'manage-attendance-settings', 'manage-notices', 'manage-leaves', 'manage-credentials']),
            'hr-manager' => $permissions->whereNotIn('name', ['manage-payroll-components']),
            'director' => $permissions->whereIn('name', ['ruby', 'view-personnel', 'view-notices', 'view-leaves', 'view-attendance']),
            'team-lead' => $permissions->whereIn('name', ['ruby', 'view-personnel', 'view-notices', 'view-leaves', 'view-attendance']),
            'accountant' => $permissions->whereNotIn('name', ['view-recruitment', 'manage-notices', 'manage-leaves', 'manage-credentials']),
            'hr-assistant' => $permissions->whereNotIn('name', ['manage-payroll-components']),
            'employee' => $permissions->whereIn('name', ['ruby', 'view-notices', 'view-leaves', 'view-attendance']),
        ];
        $roles->each(function ($role) use ($rolePermissions) {
            $role->syncPermissions($rolePermissions[$role->name]);
        });
    }
}
