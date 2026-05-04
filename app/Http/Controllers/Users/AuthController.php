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

        if (!$user || !Hash::check($request->password, $user->password)) {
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


    // login time verifyotp method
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

        if (!$otpRecord) {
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
        if (!$user) {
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

        if (!$user) {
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

        if (!$user || !$user->pin || !Hash::check($request->pin, $user->pin)) {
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
        $user = $request->user();
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated. Please log in.',
                'data' => null,
                'errors' => [
                    'token' => ['Valid authentication token is required']
                ]
            ], 401);
        }

        // Delete only the current access token when present.
        // This can be null when authentication is resolved from cache/user resolver.
        $currentToken = $user->currentAccessToken();
        if ($currentToken) {
            $currentToken->delete();
        }

        return response()->json([
            'success' => true,
            'message' => 'Logged out successfully',
            'data' => null,
            'errors' => null
        ]);
    }


    //============== FORGET PASSWORD ================

    /**
     * Step 1: Request password reset OTP
     */
    public function forgotPassword(Request $request)
    {
        $request->validate([
            'email' => 'required|string|email',
        ]);
        $user = User::where('email', $request->email)->first();
        // Always return success to prevent email enumeration
        if (!$user) {
            return response()->json([
                'success' => true,
                'message' => 'If this email exists, an OTP has been sent.',
                'data' => ['email' => $request->email],
                'error' => null,
            ], 200);
        }

        // Remove any expired or previous OTPs for this email
        EmailOtp::where('email', $request->email)
            ->orWhere('expires_at', '<', now())
            ->delete();

        // Generate and store a new OTP
        $otp = rand(100000, 999999);

        EmailOtp::create([
            'email' => $request->email,
            'otp' => $otp,
            'expires_at' => now()->addMinutes(5),
        ]);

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
        return response()->json([
            'success' => true,
            'message' => 'If this email exists, an OTP has been sent.',
            'data' => ['email' => $request->email],
            'error' => null,
        ], 200);
    }

    /**
     * Step 2: Verify OTP and return a short-lived reset token
     */
    public function verifyForgotPasswordOtp(Request $request)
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
        if (!$otpRecord) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid or expired OTP.',
                'data' => null,
                'error' => ['otp' => ['Invalid or expired OTP.']],
            ], 401);
        }

        // Mark OTP as used
        $otpRecord->update(['is_used' => true]);

        $user = User::where('email', $request->email)->first();

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'User not found.',
                'data' => null,
                'error' => null,
            ], 404);
        }

        // Issue a temporary Sanctum token scoped only for password reset.
        // Revoke any previous reset tokens first.
        $user->tokens()->where('name', 'password_reset_token')->delete();
        $resetToken = $user->createToken('password_reset_token')->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'OTP verified. Use the reset token to set a new password.',
            'data' => [
                'email' => $request->email,
                'reset_token' => $resetToken,
            ],
            'error' => null,
        ], 200);
    }

    /**
     * Step 3: Reset password using the reset token
     */
    public function resetPassword(Request $request)
    {
        $request->validate([
            'password' => 'required|string|min:8|confirmed', // requires password_confirmation field
        ]);
        // The route is protected by auth:sanctum, so the token holder is already verified
        $user = $request->user();

        if (!$user || !$user->currentAccessToken()) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated or invalid token context. Please use the Bearer token.',
                'data' => null,
                'error' => ['token' => ['Invalid token.']],
            ], 401);
        }

        // Ensure this token is specifically a reset token and not a regular session token
        $tokenName = $user->currentAccessToken()->name;

        if ($tokenName !== 'password_reset_token') {
            return response()->json([
                'success' => false,
                'message' => 'Invalid token for this action.',
                'data' => null,
                'error' => ['token' => ['Use the reset token issued after OTP verification.']],
            ], 403);
        }

        // Update the password
        $user->password = Hash::make($request->password);
        $user->save();
        // Revoke the reset token immediately after use so it can't be reused
        $user->currentAccessToken()->delete();

        // Optionally revoke all other session tokens to force re-login everywhere
        $user->tokens()->delete();

        return response()->json([
            'success' => true,
            'message' => 'Password reset successfully. Please log in with your new password.',
            'data' => ['email' => $user->email],
            'error' => null,
        ], 200);
    }
}
