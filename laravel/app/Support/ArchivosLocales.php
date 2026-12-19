<?php

namespace App\Support;

use FilesystemIterator;
use Illuminate\Support\Str;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Índice por nombre de los archivos de la carpeta /music del servidor, para
 * volver a enlazar productos cuyo archivo estaba en un sitio que ya no lo
 * sirve (p. ej. guaracharemixes.com, hoy un dominio estacionado).
 */
class ArchivosLocales
{
    private const EXTENSIONES = ['mp3', 'wav', 'zip', 'rar', '7z', 'mp4', 'mov', 'm4a', 'aif', 'aiff', 'flac'];

    /** nombre en minúsculas => [rutas relativas] */
    private array $porNombre = [];

    /** nombre sin signos (para "Cancion (Remix).mp3" vs "Cancion_Remix.mp3") => [rutas] */
    private array $porClave = [];

    public int $total = 0;

    public float $segundos = 0.0;

    public function __construct()
    {
        $inicio = microtime(true);
        $raiz = Musica::raiz();
        if (! $raiz) {
            return;
        }
        $omitir = trim((string) config('musica.preview.carpeta', 'previews-auto'), '/') . '/';
        $archivos = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($raiz, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY,
            RecursiveIteratorIterator::CATCH_GET_CHILD   // carpetas sin permiso: se saltan
        );
        foreach ($archivos as $archivo) {
            if (! $archivo->isFile() || ! in_array(Str::lower($archivo->getExtension()), self::EXTENSIONES, true)) {
                continue;
            }
            $rel = str_replace('\\', '/', substr($archivo->getPathname(), strlen($raiz) + 1));
            if (str_starts_with($rel, $omitir)) {
                continue;
            }
            $this->porNombre[Str::lower($archivo->getFilename())][] = $rel;
            $this->porClave[self::clave($archivo->getFilename())][] = $rel;
            $this->total++;
        }
        $this->segundos = microtime(true) - $inicio;
    }

    private static function clave(string $nombre): string
    {
        return preg_replace('/[^a-z0-9]/', '', Str::lower(Str::ascii(pathinfo($nombre, PATHINFO_FILENAME))))
            . '.' . Str::lower(pathinfo($nombre, PATHINFO_EXTENSION));
    }

    /** URL pública en /music del archivo con el mismo nombre, o null. */
    public function buscar(?string $url): ?string
    {
        $nombre = basename(rawurldecode((string) parse_url((string) $url, PHP_URL_PATH)));
        if ($nombre === '' || ! str_contains($nombre, '.')) {
            return null;
        }
        $candidatos = $this->porNombre[Str::lower($nombre)] ?? $this->porClave[self::clave($nombre)] ?? [];
        if (! $candidatos) {
            return null;
        }
        // Si hay varios con el mismo nombre, el que está en la carpeta de ese DJ.
        if (count($candidatos) > 1 && ($carpeta = WpCatalogo::carpetaDj($url))) {
            foreach ($candidatos as $rel) {
                foreach (explode('/', $rel) as $parte) {
                    if (WpCatalogo::coincide($carpeta, WpCatalogo::normalizar($parte))) {
                        return Musica::url($rel);
                    }
                }
            }
        }

        return Musica::url($candidatos[0]);
    }
}
