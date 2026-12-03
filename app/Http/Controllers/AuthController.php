<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

class AuthController extends Controller
{
    public function show()
    {
        if (blank(config('services.web.password'))) {
            return redirect()->route('home');
        }

        return view('login');
    }

    public function login(Request $request)
    {
        $key = 'login:'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return back()->withErrors(['password' => 'Too many attempts. Try again in '.RateLimiter::availableIn($key).' seconds.']);
        }

        $password = (string) config('services.web.password');
        if ($password === '' || ! hash_equals($password, (string) $request->input('password'))) {
            RateLimiter::hit($key, 60);

            return back()->withErrors(['password' => 'Wrong password.']);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();
        $request->session()->put('web_authed', true);

        return redirect()->intended(route('home'));
    }

    public function logout(Request $request)
    {
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
