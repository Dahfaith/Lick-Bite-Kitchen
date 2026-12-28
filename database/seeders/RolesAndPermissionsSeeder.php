<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permissions = [
            // Organization & Branches
            'businesses.view',
            'businesses.update',
            'branches.view',
            'branches.create',
            'branches.update',
            'branches.delete',
            'users.manage',
            'roles.manage',

            // Restaurant (Lick & Bite Kitchen)
            'restaurant.menu.manage',
            'restaurant.availability.override',
            'restaurant.reservations.manage',
            'restaurant.orders.view',
            'restaurant.orders.manage',

            // Jersey Store (PITCH & THREAD)
            'jersey.catalogue.manage',
            'jersey.inventory.view',
            'jersey.inventory.manage',
            'jersey.orders.view',
            'jersey.orders.manage',
            'jersey.orders.resolve_attention',

            // Delivery & Dispatch
            'delivery.zones.manage',
            'delivery.riders.manage',
            'delivery.assignments.manage',
            'rider.deliveries.manage',

            // Finance & Reports
            'payments.view',
            'reports.view',

            // Customer
            'customer.addresses.manage',
        ];

        foreach ($permissions as $permission) {
            Permission::query()->firstOrCreate([
                'name' => $permission,
                'guard_name' => 'web',
            ]);
        }

        $rolePermissions = [
            UserRole::SuperAdmin->value => $permissions,

            UserRole::RestaurantManager->value => [
                'businesses.view',
                'branches.view',
                'restaurant.menu.manage',
                'restaurant.availability.override',
                'restaurant.reservations.manage',
                'restaurant.orders.view',
                'restaurant.orders.manage',
                'delivery.assignments.manage',
                'payments.view',
                'reports.view',
            ],

            UserRole::JerseyStoreManager->value => [
                'businesses.view',
                'branches.view',
                'jersey.catalogue.manage',
                'jersey.inventory.view',
                'jersey.inventory.manage',
                'jersey.orders.view',
                'jersey.orders.manage',
                'jersey.orders.resolve_attention',
                'delivery.assignments.manage',
                'payments.view',
                'reports.view',
            ],

            UserRole::BranchManager->value => [
                'businesses.view',
                'branches.view',
                'restaurant.availability.override',
                'restaurant.reservations.manage',
                'restaurant.orders.view',
                'restaurant.orders.manage',
                'jersey.inventory.view',
                'jersey.inventory.manage',
                'jersey.orders.view',
                'jersey.orders.manage',
                'delivery.zones.manage',
                'delivery.riders.manage',
                'delivery.assignments.manage',
                'payments.view',
                'reports.view',
            ],

            UserRole::Staff->value => [
                'branches.view',
                'restaurant.reservations.manage',
                'restaurant.orders.view',
                'restaurant.orders.manage',
                'jersey.orders.view',
                'jersey.orders.manage',
            ],

            UserRole::DispatchRider->value => [
                'rider.deliveries.manage',
            ],

            UserRole::Customer->value => [
                'customer.addresses.manage',
            ],
        ];

        foreach ($rolePermissions as $roleName => $assignedPermissions) {
            $role = Role::query()->firstOrCreate([
                'name' => $roleName,
                'guard_name' => 'web',
            ]);

            $role->syncPermissions($assignedPermissions);
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
}
