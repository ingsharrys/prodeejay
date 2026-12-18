<?php

namespace App\Support;

use App\Models\Track;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Genera el preview de un track a partir de su archivo completo, sin
 * herramientas externas (en Hostinger no hay ffmpeg): se toma un trozo
 * de ~60 s desde el 35 % de la canción.
 *
 *  - MP3: se recorren los frames del audio y se corta en el límite de un
 *    frame, así el fragmento se reproduce en cualquier navegador o celular.
 *  - WAV: se copia el encabezado y un trozo de los datos (30 s, pesan más).
 *
 * El archivo puede estar en /music del propio servidor (se lee del disco)
 * o en otro sitio (se piden solo los bytes necesarios con HTTP Range).
 * Los previews se guardan en /music/previews-auto y se usa su URL pública.
 */
class PreviewAuto
{
    private const SONDA = 65536;                 // bytes iniciales para conocer el formato
    private const BYTES_POR_SEG_MAX = 40000;     // MP3 a 320 kbps

    /** @return array{estado: string, mensaje: string, url?: string} */
    public static function generar(Track $track): array
    {
        // El intento se anota ANTES de empezar: si la petición se corta (el
        // servidor del archivo tarda y Cloudflare o PHP la cortan), el lote no
        // vuelve a trabarse en este track; queda como error para reintentar.
        $track->forceFill([
            'preview_auto_at'   => now(),
            'preview_auto_info' => 'error: se interrumpió (el servidor del archivo tardó demasiado en responder)',
        ])->saveQuietly();

        $resultado = self::intentar($track);

        $track->forceFill([
            'preview_auto_at'   => now(),
            'preview_auto_info' => Str::limit($resultado['estado'] . ': ' . $resultado['mensaje'], 250, ''),
        ]);
        if ($resultado['estado'] === 'ok') {
            self::borrarAnterior($track);
            $track->preview_url = $resultado['url'];
        }
        $track->save();

        return $resultado;
    }

    /** ¿El preview actual lo generó este sistema? */
    public static function esAutomatico(?string $url): bool
    {
        return $url !== null && str_contains($url, '/' . trim((string) config('musica.preview.carpeta', 'previews-auto'), '/') . '/');
    }

    private static function intentar(Track $track): array
    {
        // 1) Preview original que venía de WordPress con otro nombre de atributo.
        if ($original = self::previewDeWordPress($track)) {
            return ['estado' => 'ok', 'mensaje' => 'se usó el preview original que venía de WordPress', 'url' => $original];
        }

        // 2) Fragmento del archivo completo.
        $url = trim((string) $track->file_url);
        if ($url === '') {
            return self::omitido('no tiene archivo completo');
        }
        if ($track->type === 'video') {
            return self::omitido('los videos necesitan un preview subido a mano');
        }

        $ext = Str::lower(pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));
        if ($ext !== '' && ! in_array($ext, ['mp3', 'wav'], true)) {
            return self::omitido("archivo .{$ext}: el preview automático solo funciona con MP3 o WAV");
        }

        try {
            $fuente = self::abrir($url);
            $sonda = $fuente->leer(0, self::SONDA);
            $tipo = self::formato($sonda);
            if ($tipo === null) {
                return self::error('el archivo no parece un MP3 ni un WAV válido');
            }

            [$clip, $segundos] = $tipo === 'wav'
                ? self::recortarWav($fuente, $sonda)
                : self::recortarMp3($fuente, $sonda);

            $url = self::guardar($track, $clip, $tipo);

            return [
                'estado'  => 'ok',
                'mensaje' => 'preview ' . strtoupper($tipo) . ' de ' . round($segundos) . ' s generado (' . round(strlen($clip) / 1048576, 1) . ' MB)',
                'url'     => $url,
            ];
        } catch (Throwable $e) {
            return self::error($e->getMessage());
        }
    }

    /**
     * La importación reconoce los atributos llamados "Preview" o "Demo"; aquí se
     * buscan otros nombres usados para el audio de muestra.
     */
    private static function previewDeWordPress(Track $track): ?string
    {
        // "Preview" y "Demo" ya los toma la importación: si el track no tiene
        // preview es porque se quitó a mano, y no se vuelve a poner.
        $nombres = ['muestra', 'escuch', 'sample', 'snippet', 'listen', 'previa', 'previo', 'teaser'];
        foreach ((array) $track->wp_attributes as $atributo) {
            $nombre = Str::lower(trim((string) ($atributo['name'] ?? '')));
            $valor = trim((string) ($atributo['value'] ?? ''));
            if ($valor === '' || ! Str::contains($nombre, $nombres)) {
                continue;
            }
            $url = preg_match('/src\s*=\s*["\']([^"\']+)["\']/i', $valor, $m) ? trim($m[1]) : $valor;
            if (preg_match('#^https?://\S+$#i', $url) && $url !== trim((string) $track->file_url)) {
                return $url;
            }
        }

        return null;
    }

    private static function omitido(string $motivo): array
    {
        return ['estado' => 'omitido', 'mensaje' => $motivo];
    }

    private static function error(string $motivo): array
    {
        return ['estado' => 'error', 'mensaje' => $motivo];
    }

    // ------------------------------------------------------------------
    // Origen del archivo
    // ------------------------------------------------------------------

    /** Archivo local (si la URL es de /music o /media de este sitio) o remoto. */
    private static function abrir(string $url): object
    {
        $local = self::rutaLocal($url);
        if ($local) {
            return new class($local) {
                public function __construct(private string $ruta) {}

                public function tamano(): int
                {
                    return (int) filesize($this->ruta);
                }

                public function leer(int $desde, int $cantidad): string
                {
                    $f = fopen($this->ruta, 'rb');
                    if (! $f) {
                        throw new RuntimeException('no se pudo abrir el archivo en el servidor');
                    }
                    fseek($f, $desde);
                    $datos = '';
                    while (strlen($datos) < $cantidad && ! feof($f)) {
                        $datos .= fread($f, min(1048576, $cantidad - strlen($datos)));
                    }
                    fclose($f);

                    return $datos;
                }
            };
        }

        if (! preg_match('#^https?://#i', $url)) {
            throw new RuntimeException('la URL del archivo no es válida');
        }

        return new class(self::urlSegura($url)) {
            private ?int $total = null;

            public function __construct(private string $url) {}

            public function tamano(): int
            {
                if ($this->total === null) {
                    $this->leer(0, 1);
                }

                return (int) $this->total;
            }

            /** Pide solo el rango de bytes necesario (HTTP Range). */
            public function leer(int $desde, int $cantidad): string
            {
                $hasta = $desde + $cantidad - 1;
                try {
                    $respuesta = Http::withHeaders([
                        'Range'      => "bytes={$desde}-{$hasta}",
                        'User-Agent' => 'Mozilla/5.0 (compatible; ProdeejayRemix-Preview/1.0)',
                    ])->connectTimeout(8)->timeout(25)->withOptions(['stream' => true])->get($this->url);
                } catch (\Illuminate\Http\Client\ConnectionException $e) {
                    // Al leer por partes, PHP informa igual un servidor caído que uno lento.
                    throw new RuntimeException('no se pudo conectar con el servidor del archivo o tardó más de 25 s en responder');
                }

                $estado = $respuesta->status();
                if ($estado === 416) {
                    return '';
                }
                if (! in_array($estado, [200, 206], true)) {
                    throw new RuntimeException("el servidor del archivo respondió HTTP {$estado}");
                }
                $tipo = Str::lower((string) $respuesta->header('Content-Type'));
                if (str_contains($tipo, 'text/html')) {
                    throw new RuntimeException('el enlace abre una página web, no el archivo de audio');
                }

                $cuerpo = $respuesta->toPsrResponse()->getBody();
                if ($estado === 206) {
                    if (preg_match('#/(\d+)\s*$#', (string) $respuesta->header('Content-Range'), $m)) {
                        $this->total = (int) $m[1];
                    }
                    $saltar = 0;
                } else {
                    // El servidor no acepta rangos: se recorre desde el inicio.
                    $this->total = (int) $respuesta->header('Content-Length') ?: null;
                    $saltar = $desde;
                }

                $datos = '';
                while (! $cuerpo->eof() && strlen($datos) < $cantidad) {
                    $trozo = $cuerpo->read(262144);
                    if ($trozo === '') {
                        break;
                    }
                    if ($saltar > 0) {
                        if (strlen($trozo) <= $saltar) {
                            $saltar -= strlen($trozo);

                            continue;
                        }
                        $trozo = substr($trozo, $saltar);
                        $saltar = 0;
                    }
                    $datos .= $trozo;
                }
                $cuerpo->close();

                return substr($datos, 0, $cantidad);
            }
        };
    }

    /** Ruta en el disco si la URL apunta a /music o /media de este mismo sitio. */
    private static function rutaLocal(string $url): ?string
    {
        $bases = [
            [rtrim((string) config('musica.url'), '/'), Musica::raiz()],
            [rtrim((string) config('filesystems.disks.media.url'), '/'), realpath((string) config('filesystems.disks.media.root')) ?: null],
        ];
        $sinEsquema = fn (string $u) => preg_replace('#^https?://(www\.)?#i', '', $u);

        foreach ($bases as [$base, $raiz]) {
            if (! $base || ! $raiz) {
                continue;
            }
            $prefijo = $sinEsquema($base) . '/';
            $limpia = $sinEsquema(strtok($url, '?#'));
            if (! str_starts_with(Str::lower($limpia), Str::lower($prefijo))) {
                continue;
            }
            $relativa = rawurldecode(substr($limpia, strlen($prefijo)));
            $real = realpath($raiz . '/' . $relativa);
            if ($real && is_file($real) && str_starts_with($real, $raiz . DIRECTORY_SEPARATOR)) {
                return $real;
            }
        }

        return null;
    }

    /** Codifica espacios y caracteres especiales de la ruta sin codificar dos veces. */
    private static function urlSegura(string $url): string
    {
        $p = parse_url($url);
        if (! $p || empty($p['host'])) {
            return $url;
        }
        $ruta = implode('/', array_map(fn ($s) => rawurlencode(rawurldecode($s)), explode('/', $p['path'] ?? '')));

        return ($p['scheme'] ?? 'https') . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '')
            . $ruta . (isset($p['query']) ? '?' . $p['query'] : '');
    }

    // ------------------------------------------------------------------
    // Formatos
    // ------------------------------------------------------------------

    private static function formato(string $inicio): ?string
    {
        if (str_starts_with($inicio, 'RIFF') && substr($inicio, 8, 4) === 'WAVE') {
            return 'wav';
        }
        if (str_starts_with($inicio, 'ID3')) {
            return 'mp3';
        }

        return self::buscarFrame($inicio, 0) !== null ? 'mp3' : null;
    }

    /** Tamaño de la etiqueta ID3v2 del inicio (portada, datos), para no cortar dentro de ella. */
    private static function tamanoId3(string $inicio): int
    {
        if (! str_starts_with($inicio, 'ID3') || strlen($inicio) < 10) {
            return 0;
        }
        $b = array_values(unpack('C4', substr($inicio, 6, 4)));
        $tam = ($b[0] << 21) | ($b[1] << 14) | ($b[2] << 7) | $b[3];
        $pie = (ord($inicio[5]) & 0x10) ? 10 : 0;

        return 10 + $tam + $pie;
    }

    /**
     * Datos de un encabezado de frame MPEG Layer III en $pos, o null.
     *
     * @return array{largo: int, muestras: int, frecuencia: int, clave: string}|null
     */
    private static function frame(string $d, int $pos): ?array
    {
        if ($pos + 4 > strlen($d) || ord($d[$pos]) !== 0xFF || (ord($d[$pos + 1]) & 0xE0) !== 0xE0) {
            return null;
        }
        $b1 = ord($d[$pos + 1]);
        $b2 = ord($d[$pos + 2]);
        $version = ($b1 >> 3) & 0x03;   // 3 = MPEG1, 2 = MPEG2, 0 = MPEG2.5
        $capa = ($b1 >> 1) & 0x03;      // 1 = Layer III
        if ($version === 1 || $capa !== 1) {
            return null;
        }
        $indiceBitrate = ($b2 >> 4) & 0x0F;
        $indiceFrecuencia = ($b2 >> 2) & 0x03;
        if ($indiceBitrate === 0 || $indiceBitrate === 15 || $indiceFrecuencia === 3) {
            return null;
        }
        $mpeg1 = $version === 3;
        $bitrates = $mpeg1
            ? [0, 32, 40, 48, 56, 64, 80, 96, 112, 128, 160, 192, 224, 256, 320]
            : [0, 8, 16, 24, 32, 40, 48, 56, 64, 80, 96, 112, 128, 144, 160];
        $frecuencias = [3 => [44100, 48000, 32000], 2 => [22050, 24000, 16000], 0 => [11025, 12000, 8000]][$version];
        $bitrate = $bitrates[$indiceBitrate] * 1000;
        $frecuencia = $frecuencias[$indiceFrecuencia];
        $relleno = ($b2 >> 1) & 0x01;
        $largo = intdiv(($mpeg1 ? 144 : 72) * $bitrate, $frecuencia) + $relleno;

        return [
            'largo'      => $largo,
            'muestras'   => $mpeg1 ? 1152 : 576,
            'frecuencia' => $frecuencia,
            'clave'      => $version . '-' . $indiceFrecuencia,
        ];
    }

    /** Primer frame real a partir de $desde (confirmado con los 3 siguientes). */
    private static function buscarFrame(string $d, int $desde): ?int
    {
        $limite = strlen($d) - 4;
        for ($i = $desde; $i < $limite; $i++) {
            if (ord($d[$i]) !== 0xFF) {
                continue;
            }
            $f = self::frame($d, $i);
            if (! $f) {
                continue;
            }
            $pos = $i + $f['largo'];
            $ok = true;
            for ($n = 0; $n < 3; $n++) {
                $sig = self::frame($d, $pos);
                if (! $sig || $sig['clave'] !== $f['clave']) {
                    $ok = false;
                    break;
                }
                $pos += $sig['largo'];
            }
            if ($ok) {
                return $i;
            }
        }

        return null;
    }

    /** @return array{0: string, 1: float} fragmento y su duración en segundos */
    private static function recortarMp3(object $fuente, string $sonda): array
    {
        $segundos = max(10, (int) config('musica.preview.segundos', 60));
        $total = $fuente->tamano();
        $inicioAudio = min(self::tamanoId3($sonda), max(0, $total - 1));
        $ventana = $segundos * self::BYTES_POR_SEG_MAX + self::SONDA;

        // Desde el 35 %. Si de ahí al final no alcanza (canción corta), se
        // prueba con el tramo final y se queda el fragmento más largo.
        $desde = max($inicioAudio, (int) floor($total * (float) config('musica.preview.inicio', 0.35)));
        $corte = self::cortarFrames($fuente->leer($desde, $ventana), $segundos);
        if ((! $corte || $corte[2] < $segundos * 0.95) && $total > 0) {
            $alterno = max($inicioAudio, $total - $ventana);
            if ($alterno < $desde) {
                $otro = self::cortarFrames($fuente->leer($alterno, $ventana), $segundos);
                if ($otro && (! $corte || $otro[2] > $corte[2])) {
                    $corte = $otro;
                }
            }
        }
        if (! $corte) {
            throw new RuntimeException('no se encontró audio MP3 válido en el archivo');
        }
        [$audio, $frames, $duracion, $cabecera] = $corte;
        if ($duracion < 5) {
            throw new RuntimeException('el archivo es demasiado corto o está dañado');
        }

        return [self::frameXing($cabecera, $frames, strlen($audio)) . $audio, $duracion];
    }

    /**
     * Frames completos desde el primero válido hasta sumar los segundos pedidos.
     *
     * @return array{0: string, 1: int, 2: float, 3: string}|null audio, frames, segundos, encabezado del 1.er frame
     */
    private static function cortarFrames(string $datos, int $segundos): ?array
    {
        $primero = self::buscarFrame($datos, 0);
        if ($primero === null) {
            return null;
        }
        // El primer frame de un MP3 VBR (Xing/Info/VBRI) no es audio: describe
        // el archivo completo y haría que el reproductor mostrara su duración.
        $cab = substr($datos, $primero, self::frame($datos, $primero)['largo']);
        if (str_contains($cab, 'Xing') || str_contains($cab, 'Info') || str_contains($cab, 'VBRI')) {
            $primero = self::buscarFrame($datos, $primero + strlen($cab));
            if ($primero === null) {
                return null;
            }
        }

        $pos = $primero;
        $frames = 0;
        $duracion = 0.0;
        $clave = self::frame($datos, $primero)['clave'];
        while ($duracion < $segundos) {
            $f = self::frame($datos, $pos);
            if (! $f || $f['clave'] !== $clave || $pos + $f['largo'] > strlen($datos)) {
                break;
            }
            $duracion += $f['muestras'] / $f['frecuencia'];
            $pos += $f['largo'];
            $frames++;
        }

        return [substr($datos, $primero, $pos - $primero), $frames, $duracion, substr($datos, $primero, 4)];
    }

    /**
     * Frame "Xing" al inicio del preview: indica cuántos frames y bytes tiene,
     * para que navegadores y celulares muestren la duración exacta.
     */
    private static function frameXing(string $cabecera, int $frames, int $bytesAudio): string
    {
        $b1 = ord($cabecera[1]) | 0x01;          // sin CRC
        $b2 = ord($cabecera[2]) & ~0x02 & 0xFF;  // sin relleno
        $b3 = ord($cabecera[3]);
        $mpeg1 = (($b1 >> 3) & 0x03) === 3;
        $mono = (($b3 >> 6) & 0x03) === 3;
        $lateral = $mpeg1 ? ($mono ? 17 : 32) : ($mono ? 9 : 17);
        $necesario = 4 + $lateral + 16;

        for ($indice = ($b2 >> 4) & 0x0F; $indice <= 14; $indice++) {
            $hdr = chr(0xFF) . chr($b1) . chr(($b2 & 0x0F) | ($indice << 4)) . chr($b3);
            $f = self::frame($hdr, 0);
            if ($f && $f['largo'] >= $necesario) {
                $cuerpo = $hdr . str_repeat("\0", $lateral) . 'Xing' . pack('N', 3)
                    . pack('N', $frames) . pack('N', $f['largo'] + $bytesAudio);

                return str_pad($cuerpo, $f['largo'], "\0");
            }
        }

        return '';  // sin espacio para el encabezado: el preview igual se reproduce
    }

    /** @return array{0: string, 1: float} fragmento y su duración en segundos */
    private static function recortarWav(object $fuente, string $sonda): array
    {
        // Se recorren los bloques del encabezado hasta "fmt " y "data".
        $pos = 12;
        $fmt = null;
        $datosDesde = null;
        $datosTam = 0;
        while ($pos + 8 <= strlen($sonda)) {
            $id = substr($sonda, $pos, 4);
            $tam = unpack('V', substr($sonda, $pos + 4, 4))[1];
            if ($id === 'fmt ') {
                $fmt = substr($sonda, $pos, 8 + $tam);
            } elseif ($id === 'data') {
                $datosDesde = $pos + 8;
                $datosTam = $tam;
                break;
            }
            $pos += 8 + $tam + ($tam % 2);
        }
        if (! $fmt || $datosDesde === null || strlen($fmt) < 24) {
            throw new RuntimeException('no se pudo leer el encabezado del WAV');
        }

        $bytesPorSeg = unpack('V', substr($fmt, 16, 4))[1];
        $bloque = max(1, unpack('v', substr($fmt, 20, 2))[1]);
        $total = $fuente->tamano();
        if ($datosTam <= 0 || $datosTam === 0xFFFFFFFF || $datosDesde + $datosTam > $total) {
            $datosTam = max(0, $total - $datosDesde);
        }

        $segundos = max(5, (int) config('musica.preview.segundos_wav', 30));
        $largo = min($datosTam, $segundos * $bytesPorSeg);
        $largo -= $largo % $bloque;
        $desde = (int) floor($datosTam * (float) config('musica.preview.inicio', 0.35));
        $desde -= $desde % $bloque;
        if ($desde + $largo > $datosTam) {
            $desde = max(0, $datosTam - $largo);
            $desde -= $desde % $bloque;
        }
        if ($largo < 5 * $bytesPorSeg) {
            throw new RuntimeException('el WAV es demasiado corto');
        }

        $audio = $fuente->leer($datosDesde + $desde, $largo);
        $audio = substr($audio, 0, strlen($audio) - (strlen($audio) % $bloque));

        $wav = 'RIFF' . pack('V', 4 + strlen($fmt) + 8 + strlen($audio)) . 'WAVE'
            . $fmt . 'data' . pack('V', strlen($audio)) . $audio;

        return [$wav, strlen($audio) / max(1, $bytesPorSeg)];
    }

    // ------------------------------------------------------------------
    // Guardado
    // ------------------------------------------------------------------

    private static function guardar(Track $track, string $clip, string $tipo): string
    {
        $carpeta = trim((string) config('musica.preview.carpeta', 'previews-auto'), '/');
        $nombre = $track->id . '-' . (Str::slug(Str::limit((string) $track->title, 60, '')) ?: 'track')
            . '-' . now()->format('ymdHis') . '.' . $tipo;

        $raiz = Musica::raiz();
        if ($raiz && is_writable($raiz)) {
            $dir = $raiz . '/' . $carpeta;
            $url = Musica::url($carpeta . '/' . $nombre);
        } else {
            $dir = public_path($carpeta);
            $url = asset($carpeta . '/' . $nombre);
        }
        if (! is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new RuntimeException("no se pudo crear la carpeta {$carpeta}");
        }
        if (@file_put_contents($dir . '/' . $nombre, $clip) === false) {
            throw new RuntimeException('no se pudo guardar el preview en el servidor');
        }

        return $url;
    }

    /** Al regenerar, se borra el preview automático anterior del track. */
    private static function borrarAnterior(Track $track): void
    {
        self::borrarArchivo($track->getOriginal('preview_url'));
    }

    /** Borra del disco un preview generado automáticamente (los demás no se tocan). */
    public static function borrarArchivo(?string $url): void
    {
        if (! self::esAutomatico($url)) {
            return;
        }
        $carpeta = trim((string) config('musica.preview.carpeta', 'previews-auto'), '/');
        $archivo = basename(rawurldecode((string) parse_url($url, PHP_URL_PATH)));
        foreach (array_filter([Musica::raiz() ? Musica::raiz() . '/' . $carpeta : null, public_path($carpeta)]) as $dir) {
            $ruta = $dir . '/' . $archivo;
            if ($archivo !== '' && is_file($ruta)) {
                @unlink($ruta);
            }
        }
    }
}
