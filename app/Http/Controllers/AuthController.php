<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class AuthController extends Controller
{
    /**
     * Login user
     */
    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|string|email',
            'password' => 'required|string',
        ]);

        $user = User::where('email', $request->email)->first();

        if (! $user || ! \Hash::check($request->password, $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid credentials',
                'data' => null,
                'error' => [
                    'email' => ['The provided credentials are incorrect.'],
                ],
            ], 401);
        }

        // ✅ Generate Sanctum Token
        $token = $user->createToken('auth_token')->plainTextToken;

        // ✅ Fetch single role (if any)
        $role = $user->roles()->first()?->name; // only one role per user

        // ✅ Fetch permissions from that role
        $permissions = $role ? $user->getPermissionsViaRoles()->pluck('name') : collect();

        // ✅ Clean user object (remove relations)
        $userData = [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'mobile' => $user->mobile,
            'cnic' => $user->cnic,
            'created_at' => $user->created_at,
            'updated_at' => $user->updated_at,
        ];

        // ✅ Return clean structured response
        return response()->json([
            'success' => true,
            'message' => 'Login successful',
            'data' => [
                'user' => $userData,
                'role' => $role,
                'permissions' => $permissions,
                'token' => $token,
            ],
            'error' => null,
        ], 200);
    }

    public function me(Request $request)
    {
        // ✅ Always use Log::info() instead of log()
        // Log::info('Authenticated user:', ['user' => $request->user()]);

        $user = $request->user(); // ✅ method call, not property

        // ✅ Fetch single role (if any)
        $role = $user->roles()->first()?->name;

        // ✅ Fetch permissions via that role
        $permissions = $role ? $user->getPermissionsViaRoles()->pluck('name') : collect();

        // ✅ Clean user object
        $userData = [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'mobile' => $user->mobile,
            'cnic' => $user->cnic,
            'created_at' => $user->created_at,
            'updated_at' => $user->updated_at,
        ];

        return response()->json([
            'success' => true,
            'message' => 'Authenticated user details fetched successfully',
            'data' => [
                'user' => $userData,
                'role' => $role,
                'permissions' => $permissions,
            ],
            'error' => null,
        ], 200);
    }
}
