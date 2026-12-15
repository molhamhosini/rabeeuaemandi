<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function show()
    {
        return view('admin.login');
    }

    public function login(Request $request)
    {
        $cred = $request->validate(['email' => 'required|email', 'password' => 'required']);
        // after 5 wrong passwords for one account, that account waits 15 minutes (whatever the device)
        $key = 'admin-login:'.strtolower($cred['email']);
        if (\Illuminate\Support\Facades\RateLimiter::tooManyAttempts($key, 5)) {
            return back()->withErrors(['email' => __('admin.locked', ['m' => (int) ceil(\Illuminate\Support\Facades\RateLimiter::availableIn($key) / 60)])])->onlyInput('email');
        }
        if (Auth::attempt($cred, true) && Auth::user()->is_admin) {
            \Illuminate\Support\Facades\RateLimiter::clear($key);
            $request->session()->regenerate();
            return redirect()->intended(route('admin.board'));
        }
        Auth::logout();
        \Illuminate\Support\Facades\RateLimiter::hit($key, 900);
        return back()->withErrors(['email' => __('site.admin.bad_login')])->onlyInput('email');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('admin.login');
    }
}
