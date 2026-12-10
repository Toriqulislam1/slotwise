<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleAndPermissionSeeder extends Seeder
{
    public function run(): void
    {
        // Reset cached roles and permissions
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // Define system permissions
        $permissions = [
            // Branches
            'branches.manage',
            'branches.view-assigned',
            'branches.schedules.update',
            // Services
            'services.manage',
            // Providers
            'providers.manage',
            'providers.leaves.approve',
            'providers.leaves.request',
            // Slots
            'slots.generate',
            // Appointments
            'appointments.book.online',
            'appointments.book.walkin',
            'appointments.view.all',
            'appointments.view.assigned',
            'appointments.view.own',
            'appointments.status.update',
            // Queue operations
            'queue.token.create',
            'queue.counter.call-next',
            'queue.counter.skip-recall',
            'queue.counter.serve-complete',
            'queue.display.view',
            // Reports & Settings
            'reports.view',
            'reports.export',
            'settings.manage',
        ];

        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        // 1. Super Admin: full access
        $superAdmin = Role::findOrCreate('Super Admin', 'web');
        $superAdmin->givePermissionTo(Permission::all());

        // 2. Admin: all except core system setting overrides
        $admin = Role::findOrCreate('Admin', 'web');
        $admin->givePermissionTo([
            'branches.manage',
            'branches.view-assigned',
            'branches.schedules.update',
            'services.manage',
            'providers.manage',
            'providers.leaves.approve',
            'slots.generate',
            'appointments.book.online',
            'appointments.book.walkin',
            'appointments.view.all',
            'appointments.status.update',
            'queue.token.create',
            'queue.counter.call-next',
            'queue.counter.skip-recall',
            'queue.counter.serve-complete',
            'queue.display.view',
            'reports.view',
            'reports.export',
        ]);

        // 3. Branch Manager: branch scoped management
        $branchManager = Role::findOrCreate('Branch Manager', 'web');
        $branchManager->givePermissionTo([
            'branches.view-assigned',
            'branches.schedules.update',
            'providers.manage',
            'providers.leaves.approve',
            'slots.generate',
            'appointments.book.online',
            'appointments.book.walkin',
            'appointments.view.all',
            'appointments.status.update',
            'queue.token.create',
            'queue.counter.call-next',
            'queue.counter.skip-recall',
            'queue.counter.serve-complete',
            'queue.display.view',
            'reports.view',
            'reports.export',
        ]);

        // 4. Receptionist: front desk & queue operation
        $receptionist = Role::findOrCreate('Receptionist', 'web');
        $receptionist->givePermissionTo([
            'branches.view-assigned',
            'slots.generate',
            'appointments.book.walkin',
            'appointments.view.all',
            'appointments.status.update',
            'queue.token.create',
            'queue.counter.call-next',
            'queue.counter.skip-recall',
            'queue.counter.serve-complete',
            'queue.display.view',
        ]);

        // 5. Service Provider / Doctor / Consultant
        $provider = Role::findOrCreate('Service Provider', 'web');
        $provider->givePermissionTo([
            'branches.view-assigned',
            'providers.leaves.request',
            'slots.generate',
            'appointments.view.assigned',
            'appointments.status.update',
            'queue.counter.call-next',
            'queue.counter.skip-recall',
            'queue.counter.serve-complete',
            'queue.display.view',
        ]);

        // 6. Customer / Patient
        $customer = Role::findOrCreate('Customer', 'web');
        $customer->givePermissionTo([
            'slots.generate',
            'appointments.book.online',
            'appointments.view.own',
            'queue.display.view',
        ]);
    }
}
