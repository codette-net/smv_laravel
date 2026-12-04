<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Synchronizes the staff permissions used by the sales-assisted placement workflow.
 *
 * This is intentionally idempotent so it can be run against an existing database
 * after a deployment; it is not limited to fresh test data.
 */
class ManualPlacementPermissionSeeder extends Seeder
{
    /** @var array<string, list<string>> */
    private const PERMISSIONS = [
        'manual_placements.create' => ['super-admin', 'admin', 'editor'],
        'manual_placements.allocate' => ['super-admin', 'admin', 'editor'],
        'manual_placements.issue_invoice' => ['super-admin', 'admin'],
        'manual_placements.release_credits' => ['super-admin', 'admin'],
        'manual_placements.record_payment' => ['super-admin', 'admin'],
        'manual_placements.cancel' => ['super-admin', 'admin'],
    ];

    public function run(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();

        foreach (array_unique(array_merge(...array_values(self::PERMISSIONS))) as $roleName) {
            Role::firstOrCreate([
                'name' => $roleName,
                'guard_name' => 'web',
            ]);
        }

        foreach (self::PERMISSIONS as $permissionName => $roleNames) {
            $permission = Permission::firstOrCreate([
                'name' => $permissionName,
                'guard_name' => 'web',
            ]);

            Role::query()
                ->whereIn('name', $roleNames)
                ->get()
                ->each(fn (Role $role) => $role->givePermissionTo($permission));
        }

        $registrar->forgetCachedPermissions();
    }
}
