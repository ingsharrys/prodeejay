<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** La app manda su idioma en Accept-Language: los mensajes de la API salen en ese idioma. */
class ApiLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $idioma = strtolower(substr((string) $request->header('Accept-Language', 'es'), 0, 2));
        app()->setLocale(in_array($idioma, ['es', 'en'], true) ? $idioma : 'es');

        return $next($request);
    }
}
