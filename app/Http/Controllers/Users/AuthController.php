<?php

namespace App\Http\Controllers\Users;

use App\Http\Controllers\Controller;
use App\Models\EmailOtp;
use App\Models\User;
use App\Notifications\SendOtpNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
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

        if (! $user || ! Hash::check($request->password, $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid credentials',
                'data' => null,
                'error' => [
                    'email' => ['The provided credentials are incorrect.'],
                ],
            ], 401);
        }

        // ✅ Remove any expired or previous OTPs
        EmailOtp::where('email', $request->email)
            ->orWhere('expires_at', '<', now())
            ->delete();

        // ✅ Generate a new 6-digit OTP
        $otp = rand(100000, 999999);

        // ✅ Store OTP in the database
        EmailOtp::create([
            'email' => $request->email,
            'otp' => $otp,
            'expires_at' => now()->addMinutes(5),
        ]);

        // ✅ Send OTP via email
        try {
            $user->notify(new SendOtpNotification($otp));
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to send OTP email. Please try again later.',
                'data' => null,
                'error' => $e->getMessage(),
            ], 500);
        }

        // ✅ Return clean success response
        return response()->json([
            'success' => true,
            'message' => 'Email and password verified. OTP sent to your email.',
            'data' => [
                'email' => $request->email,
            ],
            'error' => null,
        ], 200);
    }

    public function verifyOtp(Request $request)
    {
        $request->validate([
            'email' => 'required|string|email',
            'otp' => 'required|string|size:6',
        ]);

        $otpRecord = EmailOtp::where('email', $request->email)
            ->where('otp', $request->otp)
            ->where('is_used', false)
            ->where('expires_at', '>', now())
            ->first();

        if (! $otpRecord) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid or expired OTP.',
                'data' => null,
                'error' => ['otp' => ['Invalid or expired OTP.']],
            ], 401);
        }

        // ✅ Mark OTP as used
        $otpRecord->update(['is_used' => true]);

        $user = User::where('email', $request->email)->first();

        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'User not found.',
                'data' => null,
            ], 404);
        }

        // ✅ Generate Sanctum Token
        $token = $user->createToken('auth_token')->plainTextToken;

        // ✅ Fetch single role and permissions
        $role = $user->roles()->first()?->name;
        $permissions = $role ? $user->getPermissionsViaRoles()->pluck('name') : collect();

        // ✅ Prepare user data
        $userData = [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'mobile' => $user->mobile,
            'cnic' => $user->cnic,
            'created_at' => $user->created_at,
            'updated_at' => $user->updated_at,
        ];

        // ✅ Return final login response
        return response()->json([
            'success' => true,
            'message' => 'OTP verified successfully. Login successful.',
            'data' => [
                'user' => $userData,
                'role' => $role,
                'permissions' => $permissions,
                'token' => $token,
            ],
            'error' => null,
        ], 200);
    }

    public function setPin(Request $request)
    {
        $request->validate([
            'pin' => 'required|digits:4',
        ]);

        // ✅ Get the currently authenticated user directly from the token
        $user = $request->user();

        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'Authentication required.',
                'data' => null,
                'error' => ['auth' => ['User not authenticated.']],
            ], 401);
        }

        // ✅ Save hashed PIN
        $user->pin = Hash::make($request->pin);
        $user->pin_set_at = now();
        $user->save();

        return response()->json([
            'success' => true,
            'message' => 'PIN set successfully. You can now log in using your PIN.',
            'data' => [
                'email' => $user->email,
                'pin_set_at' => $user->pin_set_at,
            ],
            'error' => null,
        ], 200);
    }

    public function loginWithPin(Request $request)
    {
        $request->validate([
            'pin' => 'required|digits:4',
        ]);

        // ✅ Get currently authenticated user from Sanctum token
        $user = $request->user();

        if (! $user || ! $user->pin || ! Hash::check($request->pin, $user->pin)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid PIN or user not found.',
                'data' => null,
                'error' => [
                    'pin' => ['The provided PIN is incorrect.'],
                ],
            ], 401);
        }

        // ✅ Fetch role and permissions
        $role = $user->roles()->first()?->name;
        $permissions = $role ? $user->getPermissionsViaRoles()->pluck('name') : collect();

        // ✅ Prepare user data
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
            'message' => 'Login successful using PIN',
            'data' => [
                'user' => $userData,
                'role' => $role,
                'permissions' => $permissions,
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

    public function logout(Request $request)
    {
        // ✅ Delete only the current access token
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'success'=>true,
            'message' => 'Logged out successfully',
            'data'=>null,
            'errors'=>null
        ]);
    }
}
