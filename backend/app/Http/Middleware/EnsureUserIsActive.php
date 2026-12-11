<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->status !== 'active') {
            if ($request->is('api/*') || $request->expectsJson()) {
                $user->currentAccessToken()?->delete();

                return response()->json([
                    'message' => 'Your account is inactive or suspended. Please contact the administrator.',
                ], 403);
            }

            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->is('login') || $request->is('logout')) {
                return $next($request);
            }

            return redirect()->route('login')->withErrors([
                'email' => 'Your account is inactive or suspended. Please contact the administrator.',
            ]);
        }

        return $next($request);
    }
}
