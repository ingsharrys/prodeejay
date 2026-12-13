<?php

namespace App\Support;

use App\Models\Texto;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Textos editables desde el administrador: los archivos lang/ son los
 * originales y la tabla "textos" guarda solo lo que se cambió.
 */
class Textos
{
    public const IDIOMAS = ['es' => 'Español', 'en' => 'English'];

    /** Grupos editables: archivo de idioma => ámbito. */
    public const GRUPOS = [
        'messages' => 'web',
        'movil' => 'app',
    ];

    /** Textos originales del archivo lang/{idioma}/{grupo}.php. */
    public static function originales(string $idioma, string $grupo): array
    {
        $archivo = lang_path("{$idioma}/{$grupo}.php");

        return is_file($archivo) ? (array) require $archivo : [];
    }

    /** Cambios hechos en el administrador: [clave => valor]. */
    public static function cambios(string $idioma, string $grupo): array
    {
        if (! array_key_exists($grupo, self::GRUPOS)) {
            return [];
        }

        try {
            return Cache::rememberForever(self::claveCache($idioma, $grupo), fn () => Texto::where('grupo', $grupo)
                ->where('idioma', $idioma)->pluck('valor', 'clave')->all());
        } catch (Throwable) {
            return []; // sin base de datos o sin tabla (instalación)
        }
    }

    /** Textos finales de un grupo: originales + cambios. */
    public static function grupo(string $idioma, string $grupo): array
    {
        return array_merge(self::originales($idioma, $grupo), self::cambios($idioma, $grupo));
    }

    public static function olvidar(string $grupo): void
    {
        foreach (array_keys(self::IDIOMAS) as $idioma) {
            Cache::forget(self::claveCache($idioma, $grupo));
        }
    }

    private static function claveCache(string $idioma, string $grupo): string
    {
        return "textos.{$grupo}.{$idioma}";
    }
}
