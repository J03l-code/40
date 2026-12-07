<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSuperadmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user === null || ! $user->is_superadmin || $user->is_suspended) {
            abort(403, 'Acceso restringido al superadministrador de la plataforma.');
        }

        return $next($request);
    }
}
