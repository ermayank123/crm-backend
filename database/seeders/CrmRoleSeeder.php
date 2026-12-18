<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class CrmRoleSeeder extends Seeder
{
    public function run(): void
    {
        // Clear permission cache
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $groups = config('crm.modules', []);
        $roleConfig = config('crm.roles', []);

        // 1. Create CRM roles
        foreach (['admin', 'sales', 'ops'] as $roleName) {
            Role::firstOrCreate([
                'name' => $roleName,
                'guard_name' => 'web',
            ]);
        }

        // 2. Create module permissions
        foreach ($groups as $module => $group) {
            foreach (['view', 'create', 'update', 'delete'] as $action) {
                Permission::firstOrCreate([
                    'name' => "{$action}-{$module}",
                    'guard_name' => 'web',
                ]);
            }
        }

        // 3. Create separate User Management permissions
        foreach (config('crm.user_permissions', []) as $permission) {
            Permission::firstOrCreate([
                'name' => $permission,
                'guard_name' => 'web',
            ]);
        }

        // 4. Get roles
        $admin = Role::findByName('admin', 'web');
        $sales = Role::findByName('sales', 'web');
        $ops = Role::findByName('ops', 'web');

        // 5. Admin gets all permissions
        $admin->syncPermissions(Permission::all());

        // 6. Assign Sales permissions
        foreach ($groups as $module => $group) {
            if (in_array($group, $roleConfig['sales'] ?? [], true)) {
                $sales->givePermissionTo([
                    "view-{$module}",
                    "create-{$module}",
                    "update-{$module}",
                ]);
            }
        }

        // 7. Assign Operations permissions
        foreach ($groups as $module => $group) {
            if (in_array($group, $roleConfig['ops'] ?? [], true)) {
                $ops->givePermissionTo([
                    "view-{$module}",
                    "create-{$module}",
                    "update-{$module}",
                ]);
            }
        }

        // 8. Clear cache again
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
