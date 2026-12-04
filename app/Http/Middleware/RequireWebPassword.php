<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Single shared password for the web UI (WEB_PASSWORD). When it is empty the UI is open.
 */
class RequireWebPassword
{
    public function handle(Request $request, Closure $next): Response
    {
        if (blank(config('services.web.password')) || $request->session()->get('web_authed') === true) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Please log in again.'], 401);
        }

        return redirect()->guest(route('login'));
    }
}
