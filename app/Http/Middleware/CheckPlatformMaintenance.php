<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckPlatformMaintenance
{
    public function handle(Request $request, Closure $next): Response
    {
        $enabled = (bool) b40_setting('maintenance_mode', false);
        if (! $enabled) {
            return $next($request);
        }

        // Allow superadmin, login, logout, and health check during maintenance
        if (
            $request->user()?->is_superadmin
            || $request->is('iniciar-sesion', 'cerrar-sesion', 'admin*', 'up')
        ) {
            return $next($request);
        }

        $message = (string) b40_setting('maintenance_message', 'Estamos realizando mantenimiento programado en B40. Volvemos en unos minutos.');

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json(['message' => $message], 503);
        }

        return response()->view('errors.maintenance', ['message' => $message], 503);
    }
}
