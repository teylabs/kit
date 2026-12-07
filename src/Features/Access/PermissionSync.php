<?php

namespace Tey\Kit\Features\Access;

use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Tey\Concierge\Support\Roles;
use Tey\Kit\Features\Core\Registry;

/**
 * Makes the database hold the declared permissions: creates the missing ones as global rows (like Concierge's roles)
 * and grants each its default roles. A default is granted once, when it is new: `permission_defaults` records the
 * ones applied, so a default someone removed is not granted again. A default role the app does not configure is reported, not granted. Re-running changes nothing. It never revokes:
 * grants beyond the defaults, and permissions no feature declares, are kept and reported.
 */
final class PermissionSync
{
    /** @return array{created: list<string>, granted: list<string>, missing_roles: list<string>, unconfigured_roles: list<string>, skipped_grants: array<string, list<string>>, custom: list<string>, undeclared: list<string>} */
    public function run(): array
    {
        $registrar = app(PermissionRegistrar::class);
        $guard = Roles::guard();
        $catalog = app(Registry::class)->permissionCatalog();
        $report = ['created' => [], 'granted' => [], 'missing_roles' => [], 'unconfigured_roles' => [], 'skipped_grants' => [], 'custom' => [], 'undeclared' => []];
        $roles = [];
        // Grants are read and written on the pivot, loaded once: spatie's hasPermissionTo() reloads its whole cache after every create or grant (each flushes
        // it), which made a fresh sync quadratic in the permission count. Creating goes through the query, not spatie's static create(), whose duplicate
        // check reloads that cache too: the permissions are already loaded here. The cache is forgotten once, at the end.
        $pivot = config('permission.table_names.role_has_permissions', 'role_has_permissions');
        $roleKey = config('permission.column_names.role_pivot_key') ?? 'role_id';
        $permissionKey = config('permission.column_names.permission_pivot_key') ?? 'permission_id';
        $permissions = $registrar->getPermissionClass()::query()->where('guard_name', $guard)->get()->keyBy('name');
        $applied = [];
        foreach (DB::table('permission_defaults')->get(['permission', 'role']) as $row) {
            $applied[$row->role."\n".$row->permission] = true;
        }
        $grants = [];

        foreach ($catalog as $name => $declared) {
            $permission = $permissions[$name] ?? null;
            if ($permission === null) {
                $permission = $permissions[$name] = $registrar->getPermissionClass()::query()->create(['name' => $name, 'guard_name' => $guard]);
                $report['created'][] = $name;
            }
            foreach ($declared['roles'] as $roleName) {
                $role = $roles[$roleName] ??= Roles::find($roleName);
                if ($role === null && ! in_array($roleName, Roles::configured(), true)) {
                    // A role the app does not use (a starter with only owner and viewer has no admin): nothing to grant, nothing to fail.
                    $report['unconfigured_roles'][$roleName] = $roleName;
                    $report['skipped_grants'][$roleName][] = $name;

                    continue;
                }
                if ($role === null) {
                    $report['missing_roles'][$roleName] = $roleName;
                    // A role that is gone took its grants with it: when it comes back, its defaults are new again.
                    DB::table('permission_defaults')->where('role', $roleName)->delete();

                    continue;
                }
                if (isset($applied[$roleName."\n".$name])) {
                    continue;
                }
                $held = $grants[$role->getKey()] ??= array_flip(DB::table($pivot)->where($roleKey, $role->getKey())->pluck($permissionKey)->all());
                if (! isset($held[$permission->getKey()])) {
                    DB::table($pivot)->insert([$permissionKey => $permission->getKey(), $roleKey => $role->getKey()]);
                    $grants[$role->getKey()][$permission->getKey()] = true;
                    $report['granted'][] = $roleName.' '.$name;
                }
                DB::table('permission_defaults')->insert(['permission' => $name, 'role' => $roleName, 'applied_at' => now()]);
                $applied[$roleName."\n".$name] = true;
            }
        }
        $report['missing_roles'] = array_values($report['missing_roles']);
        $report['unconfigured_roles'] = array_values($report['unconfigured_roles']);

        foreach ($registrar->getPermissionClass()::query()->where('guard_name', $guard)->with('roles')->get() as $permission) {
            if (! isset($catalog[$permission->name])) {
                $report['undeclared'][] = $permission->name;

                continue;
            }
            foreach ($permission->roles as $role) {
                if (! in_array($role->name, $catalog[$permission->name]['roles'], true)) {
                    $report['custom'][] = $role->name.' '.$permission->name;
                }
            }
        }
        $registrar->forgetCachedPermissions();

        return $report;
    }
}
