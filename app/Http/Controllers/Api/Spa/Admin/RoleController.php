<?php

namespace App\Http\Controllers\Api\Spa\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    public function index(): JsonResponse
    {
        $roles = Role::with('permissions:id,name')
            ->whereNotIn('name', ['Super Admin', 'superadmin', 'super admin'])
            ->orderBy('id')
            ->get()
            ->map(function ($role) {
                $role->users_count = DB::table('model_has_roles')->where('role_id', $role->id)->count();
                return $role;
            });

        $permissionGroups = [];
        foreach (Permission::orderBy('id')->get(['id', 'name']) as $permission) {
            $group = (string) ucwords(
                (string) str($permission->name)
                    ->remove(['-create', '-read', '-update', '-delete'])
                    ->replace('-', ' ')
            );
            $permissionGroups[$group][] = $permission;
        }

        $assignableUsers = User::whereNotIn('role', ['superadmin', 'staff', 'shop-owner'])
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'role']);

        return response()->json([
            'data' => $roles,
            'permission_groups' => $permissionGroups,
            'assignable_users' => $assignableUsers,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:roles,name'],
            'permissions' => ['required', 'array', 'min:1'],
            'permissions.*' => ['integer', 'exists:permissions,id'],
        ]);

        $role = DB::transaction(function () use ($validated) {
            $created = Role::create([
                'name' => $validated['name'],
                'guard_name' => 'web',
            ]);
            $created->permissions()->sync($validated['permissions']);
            return $created;
        });

        $role->load('permissions:id,name');
        $role->users_count = 0;

        return response()->json([
            'message' => __('Role created successfully.'),
            'data' => $role,
        ], 201);
    }

    public function update(Request $request, Role $role): JsonResponse
    {
        if (in_array(strtolower($role->name), ['super admin', 'superadmin'], true)) {
            return response()->json(['message' => __('Super Admin role cannot be modified.')], 403);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('roles', 'name')->ignore($role->id)],
            'permissions' => ['required', 'array', 'min:1'],
            'permissions.*' => ['integer', 'exists:permissions,id'],
        ]);

        DB::transaction(function () use ($role, $validated) {
            $role->update(['name' => $validated['name']]);
            $role->permissions()->sync($validated['permissions']);
        });

        $fresh = $role->fresh()->load('permissions:id,name');
        $fresh->users_count = DB::table('model_has_roles')->where('role_id', $role->id)->count();

        return response()->json([
            'message' => __('Role updated successfully.'),
            'data' => $fresh,
        ]);
    }

    public function destroy(Role $role): JsonResponse
    {
        if (in_array(strtolower($role->name), ['super admin', 'superadmin'], true)) {
            return response()->json(['message' => __('Super Admin role cannot be deleted.')], 403);
        }

        $role->delete();

        return response()->json([
            'message' => __('Role deleted successfully.'),
        ]);
    }

    public function assignRole(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'exists:users,id'],
            'role_id' => ['required', 'exists:roles,id'],
        ]);

        $user = User::findOrFail($validated['user_id']);
        $role = Role::findOrFail($validated['role_id']);

        $user->roles()->sync([$role->id]);
        $user->update(['role' => $role->name]);

        return response()->json([
            'message' => __('Role assigned to user successfully.'),
        ]);
    }
}
