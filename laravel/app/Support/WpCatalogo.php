<?php

namespace App\Support;

use App\Models\Dj;
use App\Models\Genre;
use App\Models\Setting;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Lectura del catálogo de WordPress/WooCommerce y reglas para clasificar sus
 * categorías y saber dónde está el DJ de cada producto. Lo usan la
 * importación (wp:import) y el análisis (wp:analizar).
 *
 * En el sitio original el DJ aparece de varias formas:
 *  1. Atributo de taxonomía "DJ" (pa_dj).
 *  2. Como CATEGORÍA del producto ("Kalil Garcia", "Dj T800", "PACKS ALEX
 *     FUEGO"…), a veces escrita distinto ("CARLOS VELASQUEZ").
 *  3. Atributo personalizado de texto llamado "DJ".
 *  4. En la carpeta del archivo: …/dj/kalil_garcia/16_11/cancion.mp3
 *
 * Y hay categorías que no son géneros: contenedores ("1latinos",
 * "1videos"), packs ("Z Packs"), planes ("Plan Basic") y la que agrupa DJs.
 */
class WpCatalogo
{
    /** Categorías "contenedor" (por slug o por nombre normalizado): no son géneros ni DJs. */
    public const CONTENEDORES = ['1latinos', '1videos', 'uncategorized', 'sin-categorizar', 'sincategorizar', 'video', 'videos'];

    /** Palabras de géneros: una categoría con ellas no se toma por DJ (salvo pruebas fuertes). */
    private const GENEROS = '/\b(guaracha|reggaeton|regueton|salsa|bachata|cumbia|merengue|house|edm|dembow|vallenato|champeta|latin|latino|latina|latinos|pop|rock|mambo|electro|electronica|trap|moombahton|afro|tribal|circuit|hip ?hop|rnb|dancehall|baladas?|remix(es)?|mashups?|intros?|outros?|transicion(es)?|transitions?|packs?|videos?|sets?|mix(es)?|crossover|urbano|tropical|techno|trance|disco|funk|reggae|corridos|regional|aleteo|zapateo|perreo|kizomba|zouk|bolero|ranchera|retro|clasicos|classics|old ?school|navidad|navidena|christmas|decembrinas?|[0-9]{2}s|[0-9]{2}\'s|dance|banda|chicha|cuarteto|punta|soca|timba|fusion|folklor|huayno|bambuco|lambada|plena|nortena|duranguense|soul|r ?& ?b)\b/i';

    /** Categorías padre que agrupan DJs. */
    private const PADRES_DJ = '/\b(djs?|dj\'s|deejays?|remixers?|productores?)\b/i';

    /** Categorías de planes/suscripciones (no son música). */
    private const PLANES = '/^(plan|planes|membresia|membresias|suscripcion|suscripciones|subscription|subscriptions)\b/i';

    /** Carpetas /dj/<x>/ que no son nombres de DJ. */
    private const CARPETAS_GENERICAS = ['packs', 'pack', 'videos', 'video', 'tracks', 'music', 'musica', 'remixes', 'remix', 'files',
        'archivos', 'temp', 'tmp', 'uploads', 'grtracks', 'guaracharemixes', 'prodeejayremix', 'prodeejay', 'varios', 'various', 'nuevos', 'new'];

    public readonly string $prefix;

    private array $cache = [];

    /** Indicaciones manuales: ['si' => [nombre normalizado => nombre], 'no' => [...]]. */
    private array $forzados = ['si' => [], 'no' => []];

    private function __construct(string $prefix)
    {
        $this->prefix = $prefix;
        $guardados = json_decode((string) Setting::get('wp_forzar_dj', ''), true);
        foreach (['si', 'no'] as $k) {
            foreach ((array) ($guardados[$k] ?? []) as $nombre) {
                $this->forzados[$k][self::normalizar($nombre)] = $nombre;
            }
        }
    }

    /** Conecta con la base de datos de WordPress (WP_DB_* del .env). */
    public static function conectar(): self
    {
        $wp = config('services.wordpress');
        config(['database.connections.wordpress' => [
            'driver'    => 'mysql',
            'host'      => $wp['host'],
            'port'      => $wp['port'],
            'database'  => $wp['database'],
            'username'  => $wp['username'],
            'password'  => $wp['password'],
            'charset'   => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
        ]]);
        DB::purge('wordpress');

        try {
            DB::connection('wordpress')->getPdo();
        } catch (\Throwable $e) {
            throw new RuntimeException('No se pudo conectar a la base de datos de WordPress (' . $e->getMessage()
                . '). Revisa WP_DB_HOST, WP_DB_DATABASE, WP_DB_USERNAME, WP_DB_PASSWORD y WP_DB_PREFIX en el .env.');
        }

        return new self((string) $wp['prefix']);
    }

    /**
     * Indica a mano categorías que SÍ son DJs o que NO lo son (por nombre).
     * Con $guardar quedan para las próximas importaciones.
     */
    public function forzar(array $si, array $no, bool $guardar = false): void
    {
        foreach ($si as $nombre) {
            $n = self::normalizar($nombre);
            unset($this->forzados['no'][$n]);
            $this->forzados['si'][$n] = trim($nombre);
        }
        foreach ($no as $nombre) {
            $n = self::normalizar($nombre);
            unset($this->forzados['si'][$n]);
            $this->forzados['no'][$n] = trim($nombre);
        }
        unset($this->cache['clasificacion'], $this->cache['categoriasDj']);
        if ($guardar && ($si || $no)) {
            Setting::set('wp_forzar_dj', json_encode([
                'si' => array_values($this->forzados['si']),
                'no' => array_values($this->forzados['no']),
            ], JSON_UNESCAPED_UNICODE));
        }
    }

    public function forzados(): array
    {
        return $this->forzados;
    }

    public function tabla(string $tabla)
    {
        return DB::connection('wordpress')->table($this->prefix . $tabla);
    }

    public function tieneTabla(string $tabla): bool
    {
        return $this->cache['tabla:' . $tabla] ??= Schema::connection('wordpress')->hasTable($this->prefix . $tabla);
    }

    public function tieneColumna(string $tabla, string $columna): bool
    {
        return $this->cache["col:{$tabla}.{$columna}"] ??= Schema::connection('wordpress')->hasColumn($this->prefix . $tabla, $columna);
    }

    // ------------------------------------------------------------------
    // Lectura en bloque (pocas consultas aunque haya miles de productos)
    // ------------------------------------------------------------------

    /** Productos publicados (títulos sin códigos HTML como &amp;). */
    public function productos(): Collection
    {
        return $this->cache['productos'] ??= $this->tabla('posts')
            ->where('post_type', 'product')->where('post_status', 'publish')
            ->orderBy('ID')->get(['ID', 'post_title', 'post_name', 'post_date'])
            ->each(function ($p) {
                $p->post_title = self::texto($p->post_title);
            });
    }

    /** Términos de una taxonomía: term_id => {term_id, name, slug, parent, count, description}. */
    public function terminos(string $taxonomia): Collection
    {
        return $this->cache['terminos:' . $taxonomia] ??= (function () use ($taxonomia) {
            $columnas = ['t.term_id', 't.name', 't.slug', 'tt.description'];
            $columnas[] = $this->tieneColumna('term_taxonomy', 'parent') ? 'tt.parent' : DB::raw('0 as parent');
            $columnas[] = $this->tieneColumna('term_taxonomy', 'count') ? 'tt.count' : DB::raw('0 as count');

            return DB::connection('wordpress')->table($this->prefix . 'terms as t')
                ->join($this->prefix . 'term_taxonomy as tt', 't.term_id', '=', 'tt.term_id')
                ->where('tt.taxonomy', $taxonomia)
                ->get($columnas)
                ->each(function ($t) {
                    $t->name = self::texto($t->name);
                    $t->description = self::texto(strip_tags((string) $t->description));
                })
                ->keyBy('term_id');
        })();
    }

    /** product_id => [term_id, …] de una taxonomía (en el orden guardado). */
    public function relaciones(string $taxonomia): array
    {
        return $this->cache['rel:' . $taxonomia] ??= (function () use ($taxonomia) {
            $mapa = [];
            $filas = DB::connection('wordpress')->table($this->prefix . 'term_relationships as tr')
                ->join($this->prefix . 'term_taxonomy as tt', 'tr.term_taxonomy_id', '=', 'tt.term_taxonomy_id')
                ->where('tt.taxonomy', $taxonomia)
                ->orderBy('tr.object_id')->orderBy('tr.term_order')->orderBy('tt.term_id')
                ->get(['tr.object_id', 'tt.term_id']);
            foreach ($filas as $f) {
                $mapa[(int) $f->object_id][] = (int) $f->term_id;
            }

            return $mapa;
        })();
    }

    /** product_id => [meta_key => meta_value] de los productos, solo para las claves pedidas. */
    public function metaProductos(array $claves): array
    {
        $mapa = [];
        $filas = DB::connection('wordpress')->table($this->prefix . 'postmeta as pm')
            ->join($this->prefix . 'posts as p', 'p.ID', '=', 'pm.post_id')
            ->where('p.post_type', 'product')->where('p.post_status', 'publish')
            ->whereIn('pm.meta_key', $claves)
            ->orderBy('pm.meta_id')
            ->cursor();
        foreach ($filas as $f) {
            $mapa[(int) $f->post_id][$f->meta_key] = $f->meta_value;
        }

        return $mapa;
    }

    /**
     * Datos de archivo de cada producto: product_id => [archivo, preview, bpm,
     * artista, dj (nombre de atributo personalizado), atributos].
     */
    public function archivos(): array
    {
        return $this->cache['archivos'] ??= (function () {
            $datos = [];
            foreach ($this->metaProductos(['_product_attributes', '_downloadable_files']) as $id => $meta) {
                $datos[$id] = self::datosDeAtributos(
                    self::atributos($meta['_product_attributes'] ?? ''),
                    $meta['_downloadable_files'] ?? null
                );
            }

            return $datos;
        })();
    }

    /** URL pública de la imagen de una categoría (WooCommerce guarda thumbnail_id en termmeta). */
    public function fotoCategoria(int $termId): ?string
    {
        if (! $this->tieneTabla('termmeta')) {
            return null;
        }
        $foto = $this->tabla('termmeta')->where('term_id', $termId)->where('meta_key', 'thumbnail_id')->value('meta_value');
        if (! $foto) {
            return null;
        }
        $archivo = $this->tabla('postmeta')->where('post_id', (int) $foto)->where('meta_key', '_wp_attached_file')->value('meta_value');

        return $archivo ? rtrim((string) config('services.wordpress.uploads_url'), '/') . '/' . ltrim($archivo, '/') : null;
    }

    // ------------------------------------------------------------------
    // Atributos, textos y URLs
    // ------------------------------------------------------------------

    /** Texto limpio: sin códigos HTML (&amp; → &, &#8211; → –) ni espacios de más. */
    public static function texto(?string $valor): string
    {
        $t = html_entity_decode((string) $valor, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $t = html_entity_decode($t, ENT_QUOTES | ENT_HTML5, 'UTF-8');   // a veces viene doble: &amp;amp;

        return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $t));
    }

    /** Atributos personalizados (no taxonomía), en orden de posición. */
    public static function atributos(?string $serializado): array
    {
        if (! $serializado) {
            return [];
        }
        $attrs = @unserialize($serializado, ['allowed_classes' => false]);
        if (! is_array($attrs)) {
            return [];
        }
        $personalizados = array_values(array_filter($attrs, fn ($a) => is_array($a) && empty($a['is_taxonomy'])));
        usort($personalizados, fn ($a, $b) => ($a['position'] ?? 0) <=> ($b['position'] ?? 0));

        return array_map(fn ($a) => ['name' => (string) ($a['name'] ?? ''), 'value' => (string) ($a['value'] ?? '')], $personalizados);
    }

    /** URL de un valor de atributo: directa, o el src de un <video>/<audio>/<iframe>. */
    public static function extraerUrl(string $valor): ?string
    {
        if (preg_match('/src\s*=\s*["\']([^"\']+)["\']/i', $valor, $m)) {
            return trim($m[1]);
        }

        return Str::startsWith($valor, ['http://', 'https://']) ? trim($valor) : null;
    }

    /**
     * Interpreta los atributos personalizados: "Preview"/"Muestra"… = preview, la
     * primera otra URL = archivo completo; BPM, Artista y DJ como texto.
     *
     * @return array{archivo: ?string, preview: ?string, bpm: ?string, artista: ?string, dj: ?string, atributos: array}
     */
    public static function datosDeAtributos(array $attrs, ?string $descargables = null): array
    {
        $r = ['archivo' => null, 'preview' => null, 'bpm' => null, 'artista' => null, 'dj' => null, 'atributos' => $attrs];

        foreach ($attrs as $attr) {
            $nombre = Str::lower(trim($attr['name']));
            $valor = trim($attr['value']);
            if ($valor === '') {
                continue;
            }
            $url = self::extraerUrl($valor);

            if ($url && self::esNombrePreview($nombre)) {
                $r['preview'] = $url;
            } elseif ($url && ! $r['archivo']) {
                $r['archivo'] = $url;
            } elseif (! $url && ! $r['dj'] && preg_match('/^(djs?|deejay|remixer|remix by|productor)\b/', $nombre)) {
                $r['dj'] = self::texto($valor);
            } elseif (! $r['bpm'] && Str::contains($nombre, 'bpm')) {
                $r['bpm'] = self::texto($valor);
            } elseif (! $r['artista'] && Str::contains($nombre, 'artis')) {
                $r['artista'] = self::texto($valor);
            }
        }

        // Si solo había una URL y parece un demo, es el preview.
        if (! $r['preview'] && $r['archivo'] && Str::contains(Str::lower($r['archivo']), 'demo')) {
            $r['preview'] = $r['archivo'];
            $r['archivo'] = null;
        }

        // Respaldo: archivos descargables de WooCommerce.
        if (! $r['archivo'] && $descargables) {
            $files = @unserialize($descargables, ['allowed_classes' => false]);
            if (is_array($files)) {
                $primero = reset($files);
                if (is_array($primero) && ! empty($primero['file'])) {
                    $r['archivo'] = (string) $primero['file'];
                }
            }
        }

        return $r;
    }

    /** ¿El nombre del atributo indica un audio de muestra (no el archivo que se compra)? */
    public static function esNombrePreview(string $nombre): bool
    {
        return (bool) preg_match('/preview|demo|muestra|escuch|sample|snippet|listen|previa|previo|teaser/', Str::lower(Str::ascii($nombre)));
    }

    /** Nombre comparable: minúsculas, sin tildes, sin "DJ" al inicio ni signos. */
    public static function normalizar(?string $nombre): string
    {
        $n = Str::lower(Str::ascii(self::texto($nombre)));
        $n = preg_replace('/^(dj|deejay|d\.j\.?)[\s._-]+/', '', $n);

        return preg_replace('/[^a-z0-9]/', '', $n);
    }

    /** El nombre normalizado y, si empieza pegado por "dj", también sin él (djcristh → cristh). */
    private static function variantes(string $norm): array
    {
        return (str_starts_with($norm, 'dj') && strlen($norm) > 5) ? [$norm, substr($norm, 2)] : [$norm];
    }

    /**
     * ¿Dos nombres normalizados son el mismo DJ? (iguales, con/sin "dj" o con
     * una letra distinta: "velasquez" = "velazquez"). Los números deben ser
     * iguales: "Dj Remixer 1" y "Dj Remixer 3" son DJs distintos.
     */
    public static function mismoNombre(string $a, string $b): bool
    {
        foreach (self::variantes($a) as $x) {
            foreach (self::variantes($b) as $y) {
                if ($x === $y && $x !== '') {
                    return true;
                }
                if (min(strlen($x), strlen($y)) >= 8 && abs(strlen($x) - strlen($y)) <= 1
                    && preg_replace('/\D/', '', $x) === preg_replace('/\D/', '', $y) && levenshtein($x, $y) <= 1) {
                    return true;
                }
            }
        }

        return false;
    }

    /** ¿$largo empieza por $corto sin partir un número? ("remixer1" no es el inicio de "remixer15"). */
    private static function empiezaPor(string $largo, string $corto): bool
    {
        if (! str_starts_with($largo, $corto)) {
            return false;
        }
        $resto = substr($largo, strlen($corto));

        return ! ($resto !== '' && ctype_digit(substr($corto, -1)) && ctype_digit($resto[0]));
    }

    /** Carpeta de DJ en la URL del archivo (…/dj/kalil_garcia/…), normalizada. */
    public static function carpetaDj(?string $url): ?string
    {
        $ruta = (string) parse_url((string) $url, PHP_URL_PATH);
        if (preg_match('#/djs?/([^/]+)/#i', $ruta, $m)) {
            $carpeta = self::normalizar(rawurldecode($m[1]));
            if (strlen($carpeta) >= 4 && ! ctype_digit($carpeta) && ! in_array($carpeta, self::CARPETAS_GENERICAS, true)) {
                return $carpeta;
            }
        }

        return null;
    }

    /** ¿La carpeta corresponde a ese nombre? ("patrizio" ↔ "Patrizio Ginneti", "djcristh" ↔ "Dj Cristh"). */
    public static function coincide(string $carpeta, string $nombre): bool
    {
        if (self::mismoNombre($carpeta, $nombre)) {
            return true;
        }
        foreach (self::variantes($carpeta) as $c) {
            foreach (self::variantes($nombre) as $n) {
                if (strlen($c) >= 4 && strlen($n) >= 4 && (self::empiezaPor($n, $c) || self::empiezaPor($c, $n))) {
                    return true;
                }
            }
        }

        return false;
    }

    public static function pareceGenero(string $nombre): bool
    {
        return (bool) preg_match(self::GENEROS, Str::lower(Str::ascii(self::texto($nombre))));
    }

    public function esContenedor(object $categoria): bool
    {
        return in_array($categoria->slug, self::CONTENEDORES, true) || in_array(self::normalizar($categoria->name), self::CONTENEDORES, true);
    }

    // ------------------------------------------------------------------
    // Clasificación de las categorías
    // ------------------------------------------------------------------

    /**
     * Qué es cada categoría de producto:
     *  contenedor · plan (no es música) · grupo (agrupa DJs) · dj · pack · genero
     * Para dj y pack de un DJ, "dj" es el nombre del DJ al que corresponde.
     *
     * @return array<int, array{clase: string, motivo: string, dj: ?string}>
     */
    public function clasificacion(): array
    {
        return $this->cache['clasificacion'] ??= (function () {
            $categorias = $this->terminos('product_cat');
            $paDj = [];
            foreach ($this->terminos('pa_dj') as $t) {
                $paDj[self::normalizar($t->name)] = $t->name;
            }
            $conocidos = $this->djsConocidos();
            $porCategoria = [];
            foreach ($this->relaciones('product_cat') as $producto => $cats) {
                foreach ($cats as $c) {
                    $porCategoria[$c][] = $producto;
                }
            }
            $archivos = $this->archivos();
            $r = [];
            $packs = [];
            $c = fn (string $clase, string $motivo, ?string $dj = null) => ['clase' => $clase, 'motivo' => $motivo, 'dj' => $dj];

            foreach ($categorias as $id => $cat) {
                $nombre = $cat->name;
                $norm = self::normalizar($nombre);
                $bajo = Str::lower(Str::ascii($nombre));

                if (isset($this->forzados['no'][$norm])) {
                    $r[$id] = $c('genero', 'indicado a mano: no es un DJ');
                } elseif (isset($this->forzados['si'][$norm])) {
                    $r[$id] = $c('dj', 'indicado a mano', $this->nombreConocido($norm, $conocidos) ?? $nombre);
                } elseif ($this->esContenedor($cat)) {
                    $r[$id] = $c('contenedor', in_array($norm, ['video', 'videos'], true) ? 'marca los videos' : 'contenedor');
                } elseif (preg_match(self::PLANES, $bajo)) {
                    $r[$id] = $c('plan', 'planes/suscripciones: no es música');
                } elseif (preg_match(self::PADRES_DJ, $bajo) && $this->tieneHijas($id)) {
                    $r[$id] = $c('grupo', 'agrupa DJs');
                } elseif (preg_match('/^(z\s*)?packs?\b/i', $nombre)) {
                    $packs[] = $id;  // se resuelven al final, cuando ya se conocen los DJs de categorías
                } elseif (isset($paDj[$norm])) {
                    $r[$id] = $c('dj', 'se llama igual que un DJ del atributo "DJ"', $paDj[$norm]);
                } else {
                    $genero = self::pareceGenero($nombre);
                    [$coinciden, $conCarpeta] = $this->evidenciaCarpeta($porCategoria[$id] ?? [], $norm, $archivos);
                    $fuerte = $coinciden >= 5 && $coinciden >= 0.8 * $conCarpeta;
                    $igual = $genero ? null : $this->nombreConocido($norm, $conocidos);

                    if ($igual !== null) {
                        $r[$id] = $c('dj', self::normalizar($igual) === $norm ? 'es un DJ conocido' : "es el DJ «{$igual}» escrito distinto", $igual);
                    } elseif (! $genero && preg_match('/^(dj|deejay)[\s._-]+\S/i', $nombre)) {
                        $r[$id] = $c('dj', 'el nombre empieza por "DJ"', $nombre);
                    } elseif (! $genero && ($padre = $this->ancestroDj($id))) {
                        $r[$id] = $c('dj', "está dentro de la categoría «{$padre}»", $nombre);
                    } elseif ($coinciden > 0 && $coinciden >= 0.5 * $conCarpeta && (! $genero || $fuerte)) {
                        $r[$id] = $c('dj', "sus archivos están en la carpeta /dj/ de ese DJ ({$coinciden} de {$conCarpeta})", $nombre);
                    } else {
                        $r[$id] = $c('genero', $genero ? 'género' : 'sin pistas de DJ');
                    }
                }
            }

            // Packs: "PACKS ALEX FUEGO" son los packs de ese DJ; "Z Packs", "Pack General"… no tienen DJ.
            foreach ($r as $info) {
                if ($info['clase'] === 'dj') {
                    $conocidos[self::normalizar($info['dj'])] ??= $info['dj'];
                }
            }
            foreach ($packs as $id) {
                preg_match('/^(z\s*)?packs?\b[\s:._-]*(.*)$/i', $categorias[$id]->name, $m);
                $resto = trim($m[2] ?? '');
                $dj = $resto === '' ? null : ($this->nombreConocido(self::normalizar($resto), $conocidos)
                    ?? (preg_match('/^(dj|deejay)[\s._-]+\S/i', $resto) ? $resto : null)
                    ?? (str_word_count(Str::ascii($resto)) >= 2 && ! self::pareceGenero($resto) && ! preg_match('/\b(general|edit|edits|mega|vol|volumen|especial|special|exclusiv)/i', $resto) ? $resto : null));
                $r[$id] = $c('pack', $dj ? "packs del DJ {$dj}" : 'categoría de packs', $dj);
            }

            return $r;
        })();
    }

    /** [coinciden, con carpeta]: productos de la categoría cuyo archivo está en /dj/<ese nombre>/. */
    private function evidenciaCarpeta(array $productos, string $norm, array $archivos): array
    {
        $conCarpeta = 0;
        $coinciden = 0;
        foreach ($productos as $producto) {
            $carpeta = self::carpetaDj($archivos[$producto]['archivo'] ?? null);
            if ($carpeta === null) {
                continue;
            }
            $conCarpeta++;
            if (self::coincide($carpeta, $norm)) {
                $coinciden++;
            }
        }

        return [$coinciden, $conCarpeta];
    }

    /** Nombres de DJ conocidos (pa_dj, atributo de texto "DJ" y DJs de Laravel): normalizado => nombre. */
    public function djsConocidos(): array
    {
        return $this->cache['conocidos'] ??= (function () {
            $c = [];
            foreach ($this->terminos('pa_dj') as $t) {
                $c[self::normalizar($t->name)] ??= $t->name;
            }
            foreach ($this->archivos() as $d) {
                if ($d['dj']) {
                    $c[self::normalizar($d['dj'])] ??= $d['dj'];
                }
            }
            foreach (Dj::all(['name']) as $dj) {
                $c[self::normalizar($dj->name)] ??= $dj->name;
            }
            unset($c['']);

            return $c;
        })();
    }

    /** Nombre del DJ conocido que corresponde (igual o casi igual), o null. */
    private function nombreConocido(string $norm, array $conocidos): ?string
    {
        if ($norm === '') {
            return null;
        }
        if (isset($conocidos[$norm])) {
            return $conocidos[$norm];
        }
        foreach ($conocidos as $k => $nombre) {
            if (self::mismoNombre($norm, (string) $k)) {
                return $nombre;
            }
        }

        return null;
    }

    /** Categorías que corresponden a un DJ (DJ o packs de un DJ): term_id => [nombre, motivo]. */
    public function categoriasDj(): array
    {
        // Primero las categorías de DJ y después las de packs (así el DJ toma la foto y la bio de su categoría).
        return $this->cache['categoriasDj'] ??= collect($this->clasificacion())
            ->filter(fn ($c) => $c['dj'] !== null && in_array($c['clase'], ['dj', 'pack'], true))
            ->sortBy(fn ($c) => $c['clase'] === 'dj' ? 0 : 1)
            ->map(fn ($c) => ['nombre' => $c['dj'], 'motivo' => $c['motivo']])
            ->all();
    }

    /** ¿Es la categoría que agrupa a los DJs ("DJs", "Remixers"…)? */
    public function esGrupoDjs(int $termId): bool
    {
        return ($this->clasificacion()[$termId]['clase'] ?? null) === 'grupo';
    }

    private function tieneHijas(int $termId): bool
    {
        $this->cache['padres'] ??= $this->terminos('product_cat')
            ->map(fn ($c) => (int) $c->parent)->filter()->flip()->all();

        return isset($this->cache['padres'][$termId]);
    }

    /** Nombre de la categoría padre "DJs/Remixers" de la que cuelga, si existe. */
    private function ancestroDj(int $termId): ?string
    {
        $categorias = $this->terminos('product_cat');
        $actual = $categorias[$termId] ?? null;
        for ($i = 0; $actual && (int) $actual->parent > 0 && $i < 6; $i++) {
            $actual = $categorias[(int) $actual->parent] ?? null;
            if ($actual && preg_match(self::PADRES_DJ, Str::lower(Str::ascii($actual->name)))) {
                return $actual->name;
            }
        }

        return null;
    }

    // ------------------------------------------------------------------
    // Producto: DJ, género, tipo
    // ------------------------------------------------------------------

    /**
     * De dónde sale el DJ de un producto, en orden de prioridad:
     *  ['pa_dj', term_id] · ['categoria', term_id] · ['atributo', nombre] · ['carpeta', carpeta] · null
     */
    public function origenDj(int $producto): ?array
    {
        if ($term = ($this->relaciones('pa_dj')[$producto][0] ?? null)) {
            return ['pa_dj', $term];
        }
        $djCats = $this->categoriasDj();
        foreach ($this->relaciones('product_cat')[$producto] ?? [] as $cat) {
            if (isset($djCats[$cat])) {
                return ['categoria', $cat];
            }
        }
        $datos = $this->archivos()[$producto] ?? null;
        if ($datos && $datos['dj']) {
            return ['atributo', $datos['dj']];
        }
        if ($datos && ($carpeta = self::carpetaDj($datos['archivo']))) {
            return ['carpeta', $carpeta];
        }

        return null;
    }

    /** Primera categoría del producto que es un género. */
    public function categoriaGenero(int $producto): ?int
    {
        $clases = $this->clasificacion();
        foreach ($this->relaciones('product_cat')[$producto] ?? [] as $cat) {
            if (($clases[$cat]['clase'] ?? null) === 'genero') {
                return $cat;
            }
        }

        return null;
    }

    /** Tipo del track: pack, video, set o audio. */
    public function tipoDe(int $producto, string $titulo): string
    {
        $clases = $this->clasificacion();
        $categorias = $this->terminos('product_cat');
        $cats = $this->relaciones('product_cat')[$producto] ?? [];

        foreach ($cats as $cat) {
            if (($clases[$cat]['clase'] ?? null) === 'pack') {
                return 'pack';
            }
        }
        if (Str::contains(Str::lower($titulo), 'pack')) {
            return 'pack';
        }
        foreach ($cats as $cat) {
            if (in_array(self::normalizar($categorias[$cat]->name ?? ''), ['video', 'videos'], true)) {
                return 'video';
            }
        }
        $primera = isset($cats[0]) ? ($categorias[$cats[0]] ?? null) : null;
        if ($primera && ($primera->slug === 'video' || Str::contains(Str::lower($primera->name), 'video'))) {
            return 'video';
        }
        if ($primera && $primera->slug === '1videos') {
            return 'set';
        }

        return 'audio';
    }

    /** ¿El producto es un plan/suscripción y no una canción? */
    public function esPlan(int $producto): bool
    {
        $clases = $this->clasificacion();
        foreach ($this->relaciones('product_cat')[$producto] ?? [] as $cat) {
            if (($clases[$cat]['clase'] ?? null) === 'plan') {
                return true;
            }
        }

        return false;
    }

    // ------------------------------------------------------------------
    // Carpetas /dj/ sin DJ conocido
    // ------------------------------------------------------------------

    /**
     * Carpetas /dj/<x>/ agrupadas (hebershot y hebertshot son la misma) con
     * el nombre sugerido para el DJ, sacado del inicio de los nombres de sus
     * archivos (Heber_Shot_Cancion.mp3 → "Heber Shot").
     *
     * @return array<string, array{canon: string, nombre: string, total: int}> carpeta => grupo
     */
    public function carpetas(): array
    {
        return $this->cache['carpetas'] ??= (function () {
            $conteo = [];
            $candidatos = [];
            foreach ($this->archivos() as $d) {
                $carpeta = self::carpetaDj($d['archivo']);
                if (! $carpeta) {
                    continue;
                }
                $conteo[$carpeta] = ($conteo[$carpeta] ?? 0) + 1;
                $base = pathinfo(rawurldecode((string) parse_url((string) $d['archivo'], PHP_URL_PATH)), PATHINFO_FILENAME);
                $partes = preg_split('/[_\s\-.()]+/', $base, -1, PREG_SPLIT_NO_EMPTY);
                for ($k = 1; $k <= min(4, count($partes)); $k++) {
                    $nombre = implode(' ', array_slice($partes, 0, $k));
                    if (self::mismoNombre(self::normalizar($nombre), $carpeta)) {
                        $candidatos[$carpeta][$nombre] = ($candidatos[$carpeta][$nombre] ?? 0) + 1;
                        break;
                    }
                }
            }
            arsort($conteo);

            $grupos = [];
            $canonDe = [];
            foreach ($conteo as $carpeta => $n) {
                $canon = null;
                foreach (array_keys($grupos) as $g) {
                    if (self::mismoNombre($carpeta, $g)) {
                        $canon = $g;
                        break;
                    }
                }
                $canon ??= $carpeta;
                $grupos[$canon]['total'] = ($grupos[$canon]['total'] ?? 0) + $n;
                foreach ($candidatos[$carpeta] ?? [] as $nombre => $veces) {
                    $grupos[$canon]['candidatos'][$nombre] = ($grupos[$canon]['candidatos'][$nombre] ?? 0) + $veces;
                }
                $canonDe[$carpeta] = $canon;
            }

            $resultado = [];
            foreach ($canonDe as $carpeta => $canon) {
                $cands = $grupos[$canon]['candidatos'] ?? [];
                arsort($cands);
                $resultado[$carpeta] = [
                    'canon'  => $canon,
                    'nombre' => $cands ? (string) array_key_first($cands) : Str::title($canon),
                    'total'  => $grupos[$canon]['total'],
                ];
            }

            return $resultado;
        })();
    }

    // ------------------------------------------------------------------
    // DJs y géneros en Laravel
    // ------------------------------------------------------------------

    /**
     * Crea (o encuentra) en Laravel los DJs de las categorías y los agrega a
     * $indice. Devuelve term_id de la categoría => dj_id y los nombres nuevos.
     * Con $simular no guarda nada (los nuevos quedan como "nuevo:<nombre>").
     *
     * @return array{0: array<int,int|string>, 1: array<int,string>}
     */
    public function djsDeCategorias(array &$indice, bool $simular = false): array
    {
        $mapa = [];
        $nuevos = [];
        foreach ($this->categoriasDj() as $termId => $info) {
            $cat = $this->terminos('product_cat')[$termId];
            $nombre = self::nombreDj($info['nombre']);
            $esLaCategoria = self::normalizar($cat->name) === self::normalizar($nombre);
            $dj = Dj::where('wp_term_id', $termId)->first() ?? self::buscarEnIndice($indice, self::normalizar($nombre));
            if (! $dj) {
                $nuevos[self::normalizar($nombre)] = $nombre;
                if ($simular) {
                    $dj = (object) ['id' => 'nuevo:' . $nombre, 'name' => $nombre];
                    $indice[self::normalizar($nombre)] = $dj;
                    $mapa[$termId] = $dj->id;

                    continue;
                }
                $dj = Dj::create([
                    'name'       => $nombre,
                    'slug'       => self::slugLibre($esLaCategoria ? ($cat->slug ?: $nombre) : $nombre),
                    'bio'        => $esLaCategoria ? ($cat->description ?: null) : null,
                    'image_url'  => $esLaCategoria ? $this->fotoCategoria($termId) : null,
                    'wp_term_id' => $esLaCategoria ? $termId : null,
                    'active'     => true,
                ]);
                $indice[self::normalizar($dj->name)] = $dj;
            } elseif (! $simular && $dj instanceof Dj) {
                // El DJ ya existía (del atributo o de texto): toma la foto, la bio y el enlace de su categoría si no los tiene.
                $cambios = [];
                if (! $dj->image_url && ($foto = $this->fotoCategoria($termId))) {
                    $cambios['image_url'] = $foto;
                }
                if ($esLaCategoria && ! $dj->bio && $cat->description) {
                    $cambios['bio'] = $cat->description;
                }
                if ($esLaCategoria && ! $dj->wp_term_id && ! Dj::where('wp_term_id', $termId)->exists()) {
                    $cambios['wp_term_id'] = $termId;
                }
                if ($cambios) {
                    $dj->update($cambios);
                }
            }
            $mapa[$termId] = $dj->id;
        }

        return [$mapa, array_values($nuevos)];
    }

    /**
     * DJ de Laravel para el origen de un producto. Con $crear se crean los
     * que faltan (texto o carpeta); si no, se devuelven como "nuevo:<nombre>".
     */
    public function djPara(?array $origen, array $mapaCategorias, array &$indice, bool $crear = false, array $mapaPaDj = []): int|string|null
    {
        if (! $origen) {
            return null;
        }
        [$tipo, $valor] = $origen;

        if ($tipo === 'pa_dj') {
            return $mapaPaDj[$valor] ?? Dj::where('wp_term_id', $valor)->value('id');
        }
        if ($tipo === 'categoria') {
            return $mapaCategorias[$valor] ?? null;
        }
        if ($tipo === 'atributo') {
            $norm = self::normalizar($valor);
            if ($norm === '') {
                return null;
            }
            if ($dj = self::buscarEnIndice($indice, $norm)) {
                return $dj->id;
            }

            return self::nuevoDj($indice, $valor, $crear);
        }

        // Carpeta: el DJ que ya existe con ese nombre (la coincidencia más larga)…
        $mejor = null;
        $largo = 0;
        foreach ($indice as $norm => $dj) {
            if (self::coincide($valor, (string) $norm) && strlen((string) $norm) > $largo) {
                $mejor = $dj;
                $largo = strlen((string) $norm);
            }
        }
        if ($mejor) {
            return $mejor->id;
        }
        // …o uno nuevo si la carpeta tiene varios archivos (nombre sacado de los archivos).
        $grupo = $this->carpetas()[$valor] ?? null;
        if (! $grupo || $grupo['total'] < 3) {
            return null;
        }
        if ($dj = self::buscarEnIndice($indice, self::normalizar($grupo['nombre']))) {
            return $dj->id;
        }

        return self::nuevoDj($indice, $grupo['nombre'], $crear);
    }

    /** Nombre presentable para un DJ nuevo: "tom gasco" → "Tom Gasco", "ALEX FUEGO" → "Alex Fuego" ("T800" queda igual). */
    public static function nombreDj(string $nombre): string
    {
        $nombre = self::texto($nombre);
        $todoMinuscula = mb_strtolower($nombre, 'UTF-8') === $nombre;
        $todoMayuscula = mb_strtoupper($nombre, 'UTF-8') === $nombre && str_contains($nombre, ' ');
        if (preg_match('/\p{L}/u', $nombre) && ($todoMinuscula || $todoMayuscula)) {
            return mb_convert_case(mb_strtolower($nombre, 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
        }

        return $nombre;
    }

    private static function nuevoDj(array &$indice, string $nombre, bool $crear): int|string
    {
        $nombre = self::nombreDj($nombre);
        if (! $crear) {
            $indice[self::normalizar($nombre)] = (object) ['id' => 'nuevo:' . $nombre, 'name' => $nombre];

            return 'nuevo:' . $nombre;
        }
        $dj = Dj::create(['name' => $nombre, 'slug' => self::slugLibre($nombre), 'active' => true]);
        $indice[self::normalizar($nombre)] = $dj;

        return $dj->id;
    }

    /** DJ del índice con ese nombre normalizado (o casi igual). */
    private static function buscarEnIndice(array $indice, string $norm): ?object
    {
        if ($norm === '') {
            return null;
        }
        if (isset($indice[$norm])) {
            return $indice[$norm];
        }
        foreach ($indice as $k => $dj) {
            if (self::mismoNombre($norm, (string) $k)) {
                return $dj;
            }
        }

        return null;
    }

    /** term_id de pa_dj => dj_id (por wp_term_id o, si no, por nombre). */
    public function mapaPaDj(array $indice): array
    {
        $mapa = Dj::whereNotNull('wp_term_id')->pluck('id', 'wp_term_id')->all();
        $resultado = [];
        foreach ($this->terminos('pa_dj') as $t) {
            $resultado[$t->term_id] = $mapa[$t->term_id] ?? self::buscarEnIndice($indice, self::normalizar($t->name))?->id;
        }

        return array_filter($resultado);
    }

    /**
     * term_id de categoría-género => genre_id. Las categorías con el mismo
     * nombre ("EDM" y "EDM") van al mismo género. Con $crear se crean los que
     * falten.
     */
    public function mapaGeneros(bool $crear = false): array
    {
        $porNombre = [];
        foreach (Genre::orderBy('id')->get() as $g) {
            $porNombre[self::normalizar($g->name)] ??= $g->id;
        }
        $porTerm = Genre::whereNotNull('wp_term_id')->pluck('id', 'wp_term_id')->all();

        $mapa = [];
        foreach ($this->clasificacion() as $termId => $c) {
            if ($c['clase'] !== 'genero') {
                continue;
            }
            $cat = $this->terminos('product_cat')[$termId];
            $norm = self::normalizar($cat->name);
            $id = $porNombre[$norm] ?? $porTerm[$termId] ?? null;
            if (! $id && $crear) {
                $slug = Str::slug($cat->slug ?: $cat->name) ?: 'genero';
                for ($base = $slug, $n = 2; Genre::where('slug', $slug)->exists(); $n++) {
                    $slug = $base . '-' . $n;
                }
                $id = Genre::create(['name' => $cat->name, 'slug' => $slug, 'wp_term_id' => $termId])->id;
                $porNombre[$norm] = $id;
            }
            if ($id) {
                $mapa[$termId] = $id;
            }
        }

        return $mapa;
    }

    /** nombre normalizado => Dj (también por slug). */
    public static function indiceDjs(): array
    {
        $indice = [];
        foreach (Dj::orderBy('id')->get() as $dj) {
            $indice[self::normalizar($dj->name)] ??= $dj;
            $indice[self::normalizar(str_replace('-', ' ', $dj->slug))] ??= $dj;
        }
        unset($indice['']);

        return $indice;
    }

    public static function slugLibre(string $base): string
    {
        $base = Str::slug($base) ?: 'dj';
        $slug = $base;
        for ($n = 2; Dj::where('slug', $slug)->exists(); $n++) {
            $slug = $base . '-' . $n;
        }

        return $slug;
    }
}
