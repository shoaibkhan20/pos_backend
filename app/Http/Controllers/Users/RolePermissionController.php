<?php

namespace App\Http\Controllers\Users;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RolePermissionController extends Controller
{
    /**
     * Create a new role dynamically
     */
    public function createRoleWithPermissions(Request $request)
    {
        $request->validate([
            'role' => 'required|string|unique:roles,name',
            'permissions' => 'nullable|array|min:1',
            'permissions.*' => 'string|max:255',
        ]);
        // ✅ Step 1: Create the role
        $role = Role::create([
            'name' => $request->role,
            'guard_name' => 'sanctum', // adjust if using a different guard
        ]);
        $assignedPermissions = [];
        // ✅ Step 2: If permissions provided, create & assign them
        if ($request->has('permissions')) {
            foreach ($request->permissions as $permissionName) {
                $permission = Permission::firstOrCreate(
                    ['name' => $permissionName],
                    ['guard_name' => 'sanctum']
                );
                $assignedPermissions[] = $permission->name;
            }
            $role->syncPermissions($assignedPermissions);
        }
        // ✅ Step 3: Return response
        return response()->json([
            'success' => true,
            'message' => 'Role created successfully'.($assignedPermissions ? ' with permissions' : ''),
            'data' => [
                'role' => $role,
                'permissions' => $assignedPermissions,
            ],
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

    /**
     * Update a role's name and permissions
     */
    public function update(Request $request, $id)
    {
        $request->validate([
            'role' => 'required|string|unique:roles,name,'.$id,
            'permissions' => 'nullable|array',
            'permissions.*' => 'string|max:255',
        ]);

        $role = Role::find($id);
        if (! $role) {
            return response()->json([
                'success' => false,
                'message' => 'Role not found',
                'data' => null,
                'error' => null,
            ], 404);
        }

        // ✅ Update role name
        $role->update(['name' => $request->role]);

        // ✅ Sync permissions if provided
        if ($request->has('permissions')) {
            $assignedPermissions = [];

            foreach ($request->permissions as $permissionName) {
                $permission = Permission::firstOrCreate(
                    ['name' => $permissionName],
                    ['guard_name' => 'sanctum']
                );
                $assignedPermissions[] = $permission->name;
            }

            $role->syncPermissions($assignedPermissions);
        }

        return response()->json([
            'success' => true,
            'message' => 'Role updated successfully',
            'data' => [
                'role' => $role->name,
                'permissions' => $role->permissions->pluck('name'),
            ],
            'error' => null,
        ], 200);
    }

    /**
     * Delete a role
     */
    public function destroy($id)
    {
        $role = Role::find($id);

        if (! $role) {
            return response()->json([
                'success' => false,
                'message' => 'Role not found',
                'data' => null,
                'error' => null,
            ], 404);
        }

        // ✅ Optional: Check if any users have this role
        if ($role->users()->count() > 0) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot delete role — it is assigned to users.',
                'data' => null,
                'error' => null,
            ], 400);
        }
        $role->delete();
        return response()->json([
            'success' => true,
            'message' => 'Role deleted successfully',
            'data' => null,
            'error' => null,
        ], 200);
    }
}
