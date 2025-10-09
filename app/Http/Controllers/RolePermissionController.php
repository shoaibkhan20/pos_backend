<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RolePermissionController extends Controller
{
    /**
     * Create a new role dynamically
     */
    public function createRole(Request $request)
    {
        $request->validate([
            'name' => 'required|string|unique:roles,name',
        ]);

        $role = Role::create([
            'name' => $request->name,
            'guard_name' => 'sanctum', // since you're using Sanctum
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Role created successfully',
            'data' => $role,
            'error' => null,
        ], 201);
    }

    /**
     * Create permissions (if not exists) and assign them to a specific role
     */
    public function createAndAssignPermissions(Request $request)
    {
        $request->validate([
            'role' => 'required|string|exists:roles,name',
            'permissions' => 'required|array|min:1',
            'permissions.*' => 'string|max:255',
        ]);

        // ✅ Step 1: Find the role
        $role = Role::where('name', $request->role)->first();

        $assignedPermissions = [];

        // ✅ Step 2: Create permissions if not exist
        foreach ($request->permissions as $permissionName) {
            $permission = Permission::firstOrCreate(
                ['name' => $permissionName],
                ['guard_name' => 'sanctum']
            );
            $assignedPermissions[] = $permission->name;
        }

        // ✅ Step 3: Assign permissions to the role (sync = replaces old ones)
        $role->syncPermissions($assignedPermissions);

        // ✅ Step 4: Send response
        return response()->json([
            'success' => true,
            'message' => 'Permissions created and assigned successfully',
            'data' => [
                'role' => $role->name,
                'permissions' => $role->permissions->pluck('name'),
            ],
            'error' => null,
        ], 200);
    }

    public function getRolesWithPermissions()
    {
        $roles = Role::with('permissions:id,name')
            ->get(['id', 'name'])
            ->map(function ($role) {
                return [
                    'id' => $role->id,
                    'name' => $role->name,
                    'permissions' => $role->permissions->pluck('name')->toArray(), // convert to array of names
                ];
            });

        return response()->json([
            'success' => true,
            'message' => 'Roles Fetched With Permissions',
            'data' => $roles,
            'errors' => null,
        ]);
    }
}
