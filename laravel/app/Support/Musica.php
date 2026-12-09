<?php

namespace App\Support;

use DirectoryIterator;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Acceso seguro a la carpeta /music del servidor: todo lo que llega del
 * navegador se resuelve con realpath() y se rechaza si sale de la raíz.
 */
class Musica
{
    public static function raiz(): ?string
    {
        $real = realpath((string) config('musica.root'));

        return ($real && is_dir($real)) ? $real : null;
    }

    public static function profundidad(): int
    {
        return max(1, (int) config('musica.profundidad', 8));
    }

    /** @return string[] */
    public static function tipos(): array
    {
        return (array) config('musica.tipos');
    }

    /**
     * Carpeta relativa enviada por el navegador → ruta absoluta dentro de la raíz.
     *
     * @throws RuntimeException
     */
    public static function resolver(string $relativa): string
    {
        $raiz = self::raiz();
        if (! $raiz) {
            throw new RuntimeException('No se encontró la carpeta de música en el servidor ('.config('musica.root').'). Configura MUSIC_ROOT en el .env.');
        }

        $relativa = trim(str_replace('\\', '/', $relativa), '/');
        if (str_contains($relativa, "\0")) {
            throw new RuntimeException('Carpeta no válida.');
        }
        foreach (explode('/', $relativa) as $parte) {
            if ($parte === '..' || ($parte !== '' && str_starts_with($parte, '.'))) {
                throw new RuntimeException('Carpeta no válida.');
            }
        }

        $real = realpath($relativa === '' ? $raiz : $raiz.'/'.$relativa);
        if (! $real || ! is_dir($real) || ! self::dentro($real, $raiz)) {
            throw new RuntimeException('Esa carpeta no existe.');
        }

        return $real;
    }

    public static function dentro(string $ruta, string $raiz): bool
    {
        return $ruta === $raiz || str_starts_with($ruta, $raiz.DIRECTORY_SEPARATOR);
    }

    public static function relativa(string $absoluta): string
    {
        return trim(str_replace('\\', '/', substr($absoluta, strlen((string) self::raiz()))), '/');
    }

    public static function url(string $relativa): string
    {
        $partes = array_map('rawurlencode', explode('/', trim($relativa, '/')));

        return config('musica.url').'/'.implode('/', $partes);
    }

    /**
     * Contenido de una carpeta: subcarpetas y archivos de música (sin ocultos
     * ni enlaces simbólicos).
     *
     * @return array{carpetas: array<int,string>, archivos: array<int,array{nombre:string,tamano:int,fecha:int,url:string}>}
     */
    public static function listar(string $absoluta): array
    {
        $carpetas = [];
        $archivos = [];
        foreach (new DirectoryIterator($absoluta) as $item) {
            if ($item->isDot() || $item->isLink() || str_starts_with($item->getFilename(), '.')) {
                continue;
            }
            if ($item->isDir()) {
                $carpetas[] = $item->getFilename();
            } elseif ($item->isFile() && in_array(strtolower($item->getExtension()), self::tipos(), true)) {
                $archivos[] = [
                    'nombre' => $item->getFilename(),
                    'tamano' => $item->getSize(),
                    'fecha' => $item->getMTime(),
                    'url' => self::url(self::relativa($item->getPathname())),
                ];
            }
        }
        natcasesort($carpetas);
        usort($archivos, fn ($a, $b) => $b['fecha'] <=> $a['fecha']);

        return ['carpetas' => array_values($carpetas), 'archivos' => $archivos];
    }

    /** Nombre de carpeta: letras, números, espacios, guiones y guion bajo. */
    public static function nombreCarpeta(string $nombre): ?string
    {
        $nombre = preg_replace('/[^A-Za-z0-9 _\-]/', '', Str::ascii($nombre));
        $nombre = trim((string) preg_replace('/\s+/', ' ', (string) $nombre));

        return ($nombre === '' || strlen($nombre) > 60) ? null : $nombre;
    }

    /**
     * Nombre de archivo seguro con una sola extensión permitida:
     * "Mi Remix (Intro).php.mp3" → "Mi-Remix-Intro-php.mp3".
     *
     * @throws RuntimeException
     */
    public static function nombreArchivo(string $nombre): string
    {
        $nombre = basename(str_replace('\\', '/', $nombre));
        $ext = strtolower(pathinfo($nombre, PATHINFO_EXTENSION));
        if (! in_array($ext, self::tipos(), true)) {
            throw new RuntimeException('Tipo de archivo no permitido. Solo: '.implode(', ', self::tipos()).'.');
        }
        $base = Str::ascii(pathinfo($nombre, PATHINFO_FILENAME));
        $base = (string) preg_replace('/[^A-Za-z0-9_\-]+/', '-', $base);
        $base = trim((string) preg_replace('/-{2,}/', '-', $base), '-_');
        $base = $base === '' ? 'archivo' : substr($base, 0, 150);

        return $base.'.'.$ext;
    }

    /** Verifica por los primeros bytes que el archivo sea del tipo que dice. */
    public static function contenidoValido(string $ruta, string $ext): bool
    {
        try {
            $fh = fopen($ruta, 'rb');
            $c = (string) fread($fh, 16);
            fclose($fh);
        } catch (Throwable) {
            return false;
        }
        if (strlen($c) < 12) {
            return false;
        }

        return match ($ext) {
            'mp3' => str_starts_with($c, 'ID3') || (ord($c[0]) === 0xFF && (ord($c[1]) & 0xE0) === 0xE0),
            'wav' => str_starts_with($c, 'RIFF') && substr($c, 8, 4) === 'WAVE',
            'aif', 'aiff' => str_starts_with($c, 'FORM') && in_array(substr($c, 8, 4), ['AIFF', 'AIFC'], true),
            'flac' => str_starts_with($c, 'fLaC') || str_starts_with($c, 'ID3'),
            'm4a', 'mp4' => substr($c, 4, 4) === 'ftyp',
            'zip' => str_starts_with($c, "PK\x03\x04") || str_starts_with($c, "PK\x05\x06"),
            default => false,
        };
    }

    /** Nombre libre en la carpeta: "tema.mp3" → "tema-2.mp3" si ya existe. */
    public static function nombreLibre(string $carpeta, string $nombre): string
    {
        if (! file_exists($carpeta.'/'.$nombre)) {
            return $nombre;
        }
        $base = pathinfo($nombre, PATHINFO_FILENAME);
        $ext = pathinfo($nombre, PATHINFO_EXTENSION);
        for ($n = 2; file_exists("{$carpeta}/{$base}-{$n}.{$ext}"); $n++);

        return "{$base}-{$n}.{$ext}";
    }

    /** Tamaño de trozo que cabe en los límites de subida de PHP (máx. 8 MB). */
    public static function tamanoTrozo(): int
    {
        $limite = min(self::bytes(ini_get('upload_max_filesize')), self::bytes(ini_get('post_max_size')));
        $trozo = $limite > 0 ? $limite - 64 * 1024 : 8 * 1024 * 1024;

        return (int) max(256 * 1024, min(8 * 1024 * 1024, $trozo));
    }

    private static function bytes(string|false $valor): int
    {
        $valor = trim((string) $valor);
        if ($valor === '' || $valor === '0' || $valor === '-1') {
            return 0;
        }
        $n = (int) $valor;

        return match (strtolower(substr($valor, -1))) {
            'g' => $n * 1024 ** 3,
            'm' => $n * 1024 ** 2,
            'k' => $n * 1024,
            default => $n,
        };
    }
}
