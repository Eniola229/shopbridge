<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class RoleController extends Controller
{
    public function index()
    {
        $this->authorize('roles.manage');

        return view('admin.roles.index', [
            'roles' => Role::with('permissions:id,key')->withCount('admins')->orderByDesc('is_protected')->orderBy('name')->get(),
            'groups' => config('permissions'),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorize('roles.manage');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('roles', 'name')],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        $role = Role::create([
            'name' => $data['name'],
            'slug' => Str::slug($data['name']),
            'description' => $data['description'] ?? null,
        ]);

        AuditLogger::log('role.created', $role);

        return back()->with('status', 'Role created. Tick the permissions it should have, then save.');
    }

    /** Saves the whole matrix at once: permissions[role_id][] = key */
    public function update(Request $request)
    {
        $this->authorize('roles.manage');

        $request->validate(['permissions' => ['array'], 'permissions.*' => ['array'], 'permissions.*.*' => ['string']]);

        $known = Permission::pluck('id', 'key');
        $submitted = $request->input('permissions', []);

        DB::transaction(function () use ($known, $submitted) {
            foreach (Role::with('permissions:id,key')->get() as $role) {
                if ($role->isSuper()) {
                    continue; // Super Admin always has everything
                }

                $keys = array_values(array_intersect(array_keys($known->all()), $submitted[$role->id] ?? []));
                $before = $role->permissions->pluck('key')->sort()->values()->all();
                $after = collect($keys)->sort()->values()->all();

                if ($before !== $after) {
                    $role->permissions()->sync($known->only($keys)->values()->all());
                    AuditLogger::log('role.permissions_changed', $role, ['permissions' => $before], ['permissions' => $after]);
                }
            }
        });

        return back()->with('status', 'Permissions saved.');
    }

    public function destroy(Role $role)
    {
        $this->authorize('roles.manage');
        abort_if($role->is_protected, 403, 'This role is protected.');
        abort_if($role->admins()->exists(), 422, 'Move the admins on this role to another role first.');

        AuditLogger::log('role.deleted', $role);
        $role->delete();

        return back()->with('status', 'Role deleted.');
    }
}
