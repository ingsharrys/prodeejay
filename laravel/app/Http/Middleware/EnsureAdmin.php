<?php

namespace App\Http\Middleware;

use App\Support\Permisos;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Acceso al administrador según el rol del equipo (administrador, editor,
 * vendedor o analista). Ver App\Support\Permisos.
 */
class EnsureAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user?->isStaff(), 403);

        $ruta = $request->route()?->getName();
        if (! Permisos::permite($user, $ruta, $request->method())) {
            // Al entrar al panel sin acceso al dashboard, ir a su primera sección.
            if ($ruta === 'admin.dashboard' && ($inicio = Permisos::inicio($user))) {
                $destino = Permisos::SECCIONES[$inicio][1][0];

                return redirect()->route(rtrim($destino, '*'));
            }
            abort(403, Permisos::nivel($user, (string) Permisos::seccionDeRuta((string) $ruta)) === 'ver'
                ? 'Tu rol solo permite consultar esta sección, no modificarla.'
                : 'Tu rol no tiene acceso a esta sección.');
        }

        return $next($request);
    }
}
