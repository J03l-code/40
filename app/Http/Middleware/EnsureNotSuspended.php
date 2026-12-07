<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureNotSuspended
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user !== null && $user->is_suspended) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'message' => 'Tu cuenta se encuentra suspendida temporalmente.',
                ], 403);
            }

            return redirect()->route('login')->withErrors([
                'email' => 'Tu cuenta se encuentra suspendida. Contacta al administrador.',
            ]);
        }

        return $next($request);
    }
}
