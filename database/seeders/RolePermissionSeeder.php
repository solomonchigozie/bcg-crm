<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            'dashboard.view',

            'sales_rep.access',
            'sales_reps.view',

            'orders.view',
            'orders.create',
            'orders.update',
            'orders.delete',

            'orders.assignment.manage',
            'orders.assign',
            'orders.view_all',
            'orders.process',
            'orders.delivery_fee.update',

            'customers.view',
            'customers.create',
            'customers.update',

            'products.view',
            'products.create',
            'products.update',
            'products.delete',

            'offers.view',
            'offers.create',
            'offers.update',
            'offers.delete',

            'inventory.view',
            'inventory.adjust',

            'delivery.view',
            'delivery.manage',

            'remittance.view',
            'remittance.manage',

            'reports.view',

            'settings.view',
            'settings.update',

            'users.manage',

            'finance.view',
            'finance.create',
            'finance.update',
            'finance.delete',

            'payroll.view',
            'payroll.rates.manage',
            'payroll.process',

            'users.view',
            'users.create',
            'users.update',
            'users.delete',

            'roles.view',
            'roles.create',
            'roles.update',
            'roles.delete',


        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate([
                'name' => $permission,
                'guard_name' => 'web',
            ]);
        }

        $owner = Role::firstOrCreate([
            'name' => 'Owner',
            'guard_name' => 'web',
        ]);

        $staff = Role::firstOrCreate([
            'name' => 'Staff',
            'guard_name' => 'web',
        ]);

        // The Owner manages the sales team but is not itself a sales representative.
        $owner->syncPermissions(
            Permission::query()
                ->where('name', '!=', 'sales_rep.access')
                ->get()
        );

        $staff->syncPermissions([
            'dashboard.view',

            'orders.view',
            'orders.create',
            'orders.update',

            'customers.view',
            'customers.create',
            'customers.update',

            'products.view',
            'products.create',
            'products.update',

            'offers.view',
            'offers.create',
            'offers.update',

            'inventory.view',
            'inventory.adjust',

            'delivery.view',
            'delivery.manage',

            'remittance.view',

        ]);
    }
}
