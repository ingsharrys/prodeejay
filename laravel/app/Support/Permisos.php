<?php

namespace App\Support;

use App\Models\User;

/**
 * Roles del equipo y qué puede hacer cada uno en el administrador.
 *
 * Cada sección del panel agrupa rutas (por nombre). Para cada rol la
 * sección puede ser:  'todo' (ver y modificar) · 'ver' (solo lectura).
 * Si un rol no tiene la sección, no la ve en el menú y recibe 403.
 */
class Permisos
{
    public const ROLES = [
        'admin'    => 'Administrador',
        'editor'   => 'Editor',
        'vendedor' => 'Vendedor',
        'analista' => 'Analista',
    ];

    public const DESCRIPCION = [
        'admin'    => 'Acceso total: todas las secciones, pagos, impuestos y gestión del equipo.',
        'editor'   => 'Contenido del sitio: música, DJs, playlists, géneros, páginas, menú, SEO, textos y sitio.',
        'vendedor' => 'Ventas: pedidos, suscripciones de clientes, bonos de descuento y reportes.',
        'analista' => 'Solo lectura: reportes, pedidos, suscripciones, bonos y SEO, sin poder modificar nada.',
    ];

    /** Secciones del panel: nombre visible y patrones de nombres de ruta. */
    public const SECCIONES = [
        'dashboard'     => ['Dashboard', ['admin.dashboard']],
        'reportes'      => ['Reportes', ['admin.reports*']],
        'pedidos'       => ['Pedidos', ['admin.orders*']],
        'musica'        => ['Música', ['admin.tracks*', 'admin.musica*']],
        'djs'           => ['DJs', ['admin.djs*']],
        'suscripciones' => ['Suscripciones', ['admin.subs*']],
        'playlists'     => ['Playlists', ['admin.playlists*']],
        'generos'       => ['Géneros', ['admin.genres*']],
        'pagos'         => ['Pagos', ['admin.payments*']],
        'bonos'         => ['Bonos', ['admin.coupons*']],
        'impuestos'     => ['Impuestos', ['admin.taxes*']],
        'paginas'       => ['Páginas', ['admin.pages*']],
        'menu'          => ['Menú', ['admin.menu*']],
        'seo'           => ['SEO', ['admin.seo*']],
        'textos'        => ['Idiomas y textos', ['admin.textos*']],
        'sitio'         => ['Sitio', ['admin.site*']],
        'equipo'        => ['Equipo y roles', ['admin.users*']],
    ];

    /** Acceso de cada rol (el administrador tiene todo). */
    public const MATRIZ = [
        'editor' => [
            'dashboard' => 'ver', 'musica' => 'todo', 'djs' => 'todo', 'playlists' => 'todo', 'generos' => 'todo',
            'paginas' => 'todo', 'menu' => 'todo', 'seo' => 'todo', 'textos' => 'todo', 'sitio' => 'todo',
        ],
        'vendedor' => [
            'dashboard' => 'ver', 'reportes' => 'ver', 'pedidos' => 'todo', 'suscripciones' => 'todo', 'bonos' => 'todo',
        ],
        'analista' => [
            'dashboard' => 'ver', 'reportes' => 'ver', 'pedidos' => 'ver', 'suscripciones' => 'ver', 'bonos' => 'ver', 'seo' => 'ver',
        ],
    ];

    /** Rol del equipo de la persona, o null si es cliente/DJ. */
    public static function rol(?User $user): ?string
    {
        if (! $user) {
            return null;
        }
        if ($user->is_admin || $user->role === 'admin') {
            return 'admin';
        }

        return array_key_exists($user->role, self::ROLES) ? $user->role : null;
    }

    /** Sección a la que pertenece un nombre de ruta. */
    public static function seccionDeRuta(string $ruta): ?string
    {
        foreach (self::SECCIONES as $clave => [, $patrones]) {
            foreach ($patrones as $patron) {
                if (\Illuminate\Support\Str::is($patron, $ruta)) {
                    return $clave;
                }
            }
        }

        return null;
    }

    /** Nivel de acceso a una sección: 'todo', 'ver' o null. */
    public static function nivel(?User $user, string $seccion): ?string
    {
        $rol = self::rol($user);
        if ($rol === 'admin') {
            return 'todo';
        }

        return $rol ? (self::MATRIZ[$rol][$seccion] ?? null) : null;
    }

    /** ¿Puede ver la sección? */
    public static function puedeVer(?User $user, string $seccion): bool
    {
        return self::nivel($user, $seccion) !== null;
    }

    /** ¿Puede modificar en la sección? */
    public static function puedeEditar(?User $user, string $seccion): bool
    {
        return self::nivel($user, $seccion) === 'todo';
    }

    /**
     * ¿Puede usar esta ruta con este método? Las rutas del panel sin sección
     * conocida quedan solo para administradores. Las búsquedas (GET) cuentan
     * como lectura; cualquier otro método requiere permiso de edición.
     */
    public static function permite(?User $user, ?string $ruta, string $metodo): bool
    {
        $rol = self::rol($user);
        if ($rol === null) {
            return false;
        }
        if ($rol === 'admin') {
            return true;
        }
        $seccion = $ruta ? self::seccionDeRuta($ruta) : null;
        if ($seccion === null) {
            return false;
        }
        $nivel = self::nivel($user, $seccion);
        if ($nivel === null) {
            return false;
        }

        if ($nivel === 'todo') {
            return true;
        }

        // Solo lectura: puede consultar, pero no abrir formularios de crear o editar.
        return in_array(strtoupper($metodo), ['GET', 'HEAD'], true)
            && ! preg_match('/\.(create|edit|nuevo|editar)$/', (string) $ruta);
    }

    /** Primera sección que la persona puede ver (para redirigir). */
    public static function inicio(?User $user): ?string
    {
        foreach (array_keys(self::SECCIONES) as $seccion) {
            if (self::puedeVer($user, $seccion)) {
                return $seccion;
            }
        }

        return null;
    }
}
