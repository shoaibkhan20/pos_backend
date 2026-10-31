<?php

namespace App\Http\Controllers\Users;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function index()
    {
        // ✅ Eager load user's role and that role's permissions
        $users = User::with('roles.permissions')->orderBy('id', 'asc')->tap(fn ($query) => $this->applySearch($query))->paginate($this->pageSize());
        // ✅ Format data for clean response
        $data = $users->getCollection()->map(function ($user) {
            $role = $user->roles->first(); // only one role per user

            return [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'mobile' => $user->mobile,
                'cnic' => $user->cnic,
                'role' => $role ? $role->name : null,
                'permissions' => $role ? $role->permissions->pluck('name') : [],
                'created_at' => $user->created_at,
            ];
        });

        // ✅ Return standard response
        return response()->json([
            'success' => true,
            'message' => 'Users retrieved successfully',
            'data' => $data,
            'pagination' => $this->pagination($users),
            'error' => null,
        ], 200);
    }

    /**
     * Register a new user
     */
    public function register(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'mobile' => 'required|string|max:20|unique:users',
            'cnic' => 'required|string|max:20|unique:users',
            'role' => 'nullable|string|exists:roles,name', // role must exist in roles table (optional)
            'password' => 'required|string|min:6',
        ]);

        // ✅ Create user
        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'mobile' => $request->mobile,
            'cnic' => $request->cnic,
            'password' => Hash::make($request->password),
        ]);

        // ✅ Assign role dynamically (if provided)
        if ($request->filled('role')) {
            $user->syncRoles([$request->role]);
        }

        return response()->json([
            'success' => true,
            'message' => 'User registered successfully',
            'data' => $user,
            'error' => null,
        ], 201);

    }

    /**
     * ✅ Show single user details with role and permissions
     */
    public function show($id)
    {
        $user = User::with('roles.permissions')->find($id);

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'User not found',
                'data' => null,
                'error' => [],
            ], 404);
        }

        $role = $user->roles->first();

        $data = [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'mobile' => $user->mobile,
            'cnic' => $user->cnic,
            'role' => $role ? $role->name : null,
            'permissions' => $role ? $role->permissions->pluck('name') : [],
            'created_at' => $user->created_at,
            'updated_at' => $user->updated_at,
        ];

        return response()->json([
            'success' => true,
            'message' => 'User fetched successfully',
            'data' => $data,
            'error' => null,
        ], 200);
    }

    /**
     * ✅ Update an existing user
     */
    public function update(Request $request, $id)
    {
        $user = User::find($id);

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'User not found',
                'data' => null,
                'error' => [],
            ], 404);
        }
        $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'email' => 'sometimes|required|string|email|max:255|unique:users,email,' . $user->id,
            'mobile' => 'sometimes|required|string|max:20|unique:users,mobile,' . $user->id,
            'cnic' => 'sometimes|required|string|max:20|unique:users,cnic,' . $user->id,
            'password' => 'nullable|string|min:6|confirmed',
            'role' => 'sometimes|required|string|exists:roles,name',
        ]);
        // ✅ Update fields
        $user->update([
            'name' => $request->name ?? $user->name,
            'email' => $request->email ?? $user->email,
            'mobile' => $request->mobile ?? $user->mobile,
            'cnic' => $request->cnic ?? $user->cnic,
            'password' => $request->password
                ? Hash::make($request->password)
                : $user->password,
        ]);
        // ✅ Update role (if provided)
        if ($request->filled('role')) {
            $user->syncRoles([$request->role]);
        }
        // ✅ Refresh user with updated role + permissions
        $user->load('roles.permissions');
        $role = $user->roles->first();
        $data = [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'mobile' => $user->mobile,
            'cnic' => $user->cnic,
            'role' => $role ? $role->name : null,
            'permissions' => $role ? $role->permissions->pluck('name') : [],
            'updated_at' => $user->updated_at,
        ];

        return response()->json([
            'success' => true,
            'message' => 'User updated successfully',
            'data' => $data,
            'error' => null,
        ], 200);
    }

    /**
     * ✅ Soft delete a user
     */
    public function destroy($id)
    {
        $user = User::find($id);
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'User not found',
                'data' => null,
                'error' => [],
            ], 404);
        }
        $user->delete(); // soft deletes — sets deleted_at timestamp
        return response()->json([
            'success' => true,
            'message' => 'User deleted successfully',
            'data' => null,
            'error' => null,
        ], 200);
    }

    /**
     * ✅ List all soft-deleted users
     */
    public function trashedUsers()
    {
        $users = User::onlyTrashed()->with('roles.permissions')->orderBy('id', 'asc')->tap(fn ($query) => $this->applySearch($query))->paginate($this->pageSize());

        $data = $users->getCollection()->map(function ($user) {
            $role = $user->roles->first();

            return [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'mobile' => $user->mobile,
                'cnic' => $user->cnic,
                'role' => $role ? $role->name : null,
                'permissions' => $role ? $role->permissions->pluck('name') : [],
                'deleted_at' => $user->deleted_at,
                'created_at' => $user->created_at,
            ];
        });
        return response()->json([
            'success' => true,
            'message' => 'Trashed users retrieved successfully',
            'data' => $data,
            'pagination' => $this->pagination($users),
            'error' => null,
        ], 200);
    }

    // Restore a soft-deleted user
    public function restore($id)
    {
        $user = User::onlyTrashed()->find($id);

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Deleted user not found',
                'data' => null,
                'error' => [],
            ], 404);
        }

        $user->restore();

        return response()->json([
            'success' => true,
            'message' => 'User restored successfully',
            'data' => null,
            'error' => null,
        ], 200);
    }

    // Permanently delete a user
    public function forceDelete($id)
    {
        $user = User::withTrashed()->find($id);
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'User not found',
                'data' => null,
                'error' => [],
            ], 404);
        }
        $user->forceDelete();
        return response()->json([
            'success' => true,
            'message' => 'User permanently deleted',
            'data' => null,
            'error' => null,
        ], 200);
    }
}
