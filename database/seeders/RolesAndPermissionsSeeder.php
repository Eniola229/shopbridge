<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

/** Safe to run again: it only adds what is missing and never removes a role's permissions. */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $all = [];

        foreach (config('permissions') as $group => $items) {
            foreach ($items as $key => $label) {
                $permission = Permission::firstOrCreate(
                    ['key' => $key],
                    ['id' => Permission::idFor($key), 'group' => $group, 'label' => $label]
                );
                $all[$key] = $permission->id;
            }
        }

        foreach (config('roles') as $slug => $def) {
            $role = Role::firstOrCreate(
                ['slug' => $slug],
                ['id' => Role::idFor($slug), 'name' => $def['name'], 'description' => $def['description'], 'is_protected' => $def['protected']]
            );

            if ($role->wasRecentlyCreated) {
                $ids = in_array('*', $def['permissions'], true)
                    ? array_values($all)
                    : array_values(array_intersect_key($all, array_flip($def['permissions'])));
                $role->permissions()->sync($ids);
            }
        }
    }
}
