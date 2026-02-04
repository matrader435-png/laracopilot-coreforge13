<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Core\Services\User\UserService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Authenticated Session Controller
 * 
 * Handles login, logout with comprehensive audit logging
 * 
 * ENFORCES:
 * - Status rules (active = allowed, suspended/locked = blocked)
 * - Failed attempt tracking
 * - Auto-lock after 5 failed attempts
 * - Mandatory audit logging
 */
class AuthenticatedSessionController extends Controller
{
    private UserService $userService;

    public function __construct(UserService $userService)
    {
        $this->userService = $userService;
    }

    /**
     * Display login form
     */
    public function create()
    {
        return view('auth.login');
    }

    /**
     * Handle login request
     * 
     * AUDIT POINTS:
     * - Successful login → logged
     * - Failed login → logged
     * - Blocked login (suspended/locked) → logged as security violation
     */
    public function store(Request $request)
    {
        $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = \App\Models\User::where('email', $request->email)->first();

        // Check if user exists
        if (!$user) {
            // Don't reveal if user exists or not (security)
            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        // Status check: suspended
        if ($user->isSuspended()) {
            $this->userService->recordLoginAttempt($user, false, $request->ip());
            
            throw ValidationException::withMessages([
                'email' => ['This account has been suspended. Contact administrator.'],
            ]);
        }

        // Status check: locked
        if ($user->isLocked()) {
            $this->userService->recordLoginAttempt($user, false, $request->ip());
            
            throw ValidationException::withMessages([
                'email' => ['This account is locked due to security policy. Contact administrator.'],
            ]);
        }

        // Attempt authentication
        if (!Auth::attempt($request->only('email', 'password'), $request->boolean('remember'))) {
            // Failed login
            $this->userService->recordLoginAttempt($user, false, $request->ip());
            
            // Calculate remaining attempts before auto-lock
            $remaining = 5 - $user->fresh()->failed_login_attempts;
            
            throw ValidationException::withMessages([
                'email' => [
                    'The provided credentials are incorrect.',
                    $remaining > 0 ? "Warning: {$remaining} attempts remaining before account lock." : ''
                ],
            ]);
        }

        // Successful login
        $request->session()->regenerate();
        $this->userService->recordLoginAttempt($user, true, $request->ip());

        // Check if password change required
        if ($user->requiresPasswordChange()) {
            return redirect()->route('password.change')
                ->with('warning', 'You must change your password before continuing.');
        }

        return redirect()->intended(route('dashboard'));
    }

    /**
     * Handle logout request
     * 
     * AUDIT: Logout is logged
     */
    public function destroy(Request $request)
    {
        $user = Auth::user();

        if ($user) {
            $this->userService->recordLogout($user);
        }

        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }
}