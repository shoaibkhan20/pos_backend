<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    /**
     * Login user
     */
    public function login(Request $request)
    {
        $request->validate([
            'email'    => 'required|string|email',
            'password' => 'required|string',
        ]);

        $user = User::where('email', $request->email)->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid credentials',
                'data'    => null,
                'error'   => [
                    'email' => ['The provided credentials are incorrect.']
                ],
            ], 401);
        }

        // Hide password before sending user data
        unset($user->password);

        return response()->json([
            'success' => true,
            'message' => 'Login successful',
            'data'    => $user,
            'error'   => null,
        ]);
    }
}
