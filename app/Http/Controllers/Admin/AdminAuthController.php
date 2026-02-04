<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class AdminAuthController extends Controller
{
    public function showLogin()
    {
        if (session('admin_logged_in')) {
            return redirect()->route('admin.dashboard');
        }
        return view('admin.login');
    }

    public function login(Request $request)
    {
        $credentials = [
            'admin@fde.gov.pk' => 'admin123',
            'coordinator@fde.gov.pk' => 'coordinator123',
            'supervisor@fde.gov.pk' => 'supervisor123'
        ];
        
        $email = $request->email;
        $password = $request->password;
        
        if (isset($credentials[$email]) && $credentials[$email] === $password) {
            session([
                'admin_logged_in' => true,
                'admin_user' => explode('@', $email)[0],
                'admin_email' => $email,
                'admin_role' => $this->determineRole($email)
            ]);
            return redirect()->route('admin.dashboard')->with('success', 'Welcome to TLMS Admin Panel');
        }
        
        return back()->withErrors(['email' => 'Invalid credentials. Please check your email and password.'])->withInput();
    }

    public function logout()
    {
        session()->forget(['admin_logged_in', 'admin_user', 'admin_email', 'admin_role']);
        return redirect()->route('admin.login')->with('success', 'You have been logged out successfully.');
    }

    private function determineRole($email)
    {
        if (strpos($email, 'admin') !== false) return 'Administrator';
        if (strpos($email, 'coordinator') !== false) return 'Training Coordinator';
        if (strpos($email, 'supervisor') !== false) return 'Supervisor';
        return 'Staff';
    }
}