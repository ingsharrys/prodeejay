<?php

namespace App\Support;

use App\Models\Dj;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Lectura del catálogo de WordPress/WooCommerce y reglas para saber dónde
 * está el DJ de cada producto. Lo usan la importación (wp:import) y el
 * análisis (wp:analizar).
 *
 * En el sitio original el DJ aparece de varias formas:
 *  1. Atributo de taxonomía "DJ" (pa_dj).
 *  2. Como CATEGORÍA del producto (p. ej. "Kalil Garcia"), a veces dentro
 *     de una categoría "DJs"; antes esas categorías se tomaban por géneros.
 *  3. Atributo personalizado llamado "DJ".
 *  4. En la carpeta del archivo: .../dj/kalil_garcia/16_11/cancion.mp3
 */
class WpCatalogo
{
    /** Categorías "contenedor" que no son géneros ni DJs. */
    public const CONTENEDORES = ['1latinos', '1videos', 'uncategorized', 'sin-categorizar'];

    /** Palabras de géneros: una categoría con ellas no se toma por DJ (salvo que exista en pa_dj). */
    private const GENEROS = '/\b(guaracha|reggaeton|regueton|reguetón|salsa|bachata|cumbia|merengue|house|edm|dembow|vallenato|champeta|latin|latino|latina|latinos|pop|rock|mambo|electro|electronica|trap|moombahton|afro|tribal|circuit|hip ?hop|rnb|dancehall|baladas?|remix(es)?|mashups?|intros?|outros?|transicion(es)?|packs?|videos?|sets?|mix(es)?|crossover|urbano|tropical|techno|trance|disco|funk|reggae|corridos|regional|aleteo|zapateo|perreo|kizomba|zouk|bolero|ranchera|retro|clasicos|old ?school|navidad|decembrinas?|[0-9]{2}s)\b/i';

    /** Categorías padre que agrupan DJs. */
    private const PADRES_DJ = '/\b(djs?|dj\'s|deejays?|remixers?|productores?)\b/i';

    public readonly string $prefix;

    private array $cache = [];

    private function __construct(string $prefix)
    {
        $this->prefix = $prefix;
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

    /** Productos publicados. */
    public function productos(): Collection
    {
        return $this->cache['productos'] ??= $this->tabla('posts')
            ->where('post_type', 'product')->where('post_status', 'publish')
            ->orderBy('ID')->get(['ID', 'post_title', 'post_name', 'post_date']);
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
    // Atributos y URLs
    // ------------------------------------------------------------------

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
     * Interpreta los atributos personalizados: "Preview"/"Demo" = preview, la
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
                $r['dj'] = $valor;
            } elseif (! $r['bpm'] && Str::contains($nombre, 'bpm')) {
                $r['bpm'] = $valor;
            } elseif (! $r['artista'] && (Str::contains($nombre, 'artista') || Str::contains($nombre, 'artist'))) {
                $r['artista'] = $valor;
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
        $n = Str::lower(Str::ascii(trim((string) $nombre)));
        $n = preg_replace('/^(dj|deejay|d\.j\.?)[\s._-]+/', '', $n);

        return preg_replace('/[^a-z0-9]/', '', $n);
    }

    /** Carpeta de DJ en la URL del archivo (…/dj/kalil_garcia/…), normalizada. */
    public static function carpetaDj(?string $url): ?string
    {
        $ruta = (string) parse_url((string) $url, PHP_URL_PATH);
        if (preg_match('#/djs?/([^/]+)/#i', $ruta, $m)) {
            $carpeta = self::normalizar(rawurldecode($m[1]));
            if (strlen($carpeta) >= 4 && ! ctype_digit($carpeta)) {
                return $carpeta;
            }
        }

        return null;
    }

    /** ¿La carpeta corresponde a ese nombre? ("patrizio" ↔ "Patrizio Ginneti"). */
    public static function coincide(string $carpeta, string $nombre): bool
    {
        if ($carpeta === '' || $nombre === '') {
            return false;
        }

        return $carpeta === $nombre
            || (strlen($carpeta) >= 4 && strlen($nombre) >= 4 && (str_starts_with($nombre, $carpeta) || str_starts_with($carpeta, $nombre)));
    }

    public static function pareceGenero(string $nombre): bool
    {
        return (bool) preg_match(self::GENEROS, Str::lower(Str::ascii($nombre)));
    }

    // ------------------------------------------------------------------
    // Clasificación: ¿qué categorías son DJs?
    // ------------------------------------------------------------------

    /**
     * Categorías de producto que en realidad son DJs: term_id => motivo.
     */
    public function categoriasDj(): array
    {
        return $this->cache['categoriasDj'] ??= (function () {
            $categorias = $this->terminos('product_cat');
            $nombresDj = [];
            foreach ($this->terminos('pa_dj') as $t) {
                $nombresDj[self::normalizar($t->name)] = true;
            }
            $porCategoria = [];
            foreach ($this->relaciones('product_cat') as $producto => $cats) {
                foreach ($cats as $c) {
                    $porCategoria[$c][] = $producto;
                }
            }
            $archivos = $this->archivos();

            $resultado = [];
            foreach ($categorias as $id => $cat) {
                if (in_array($cat->slug, self::CONTENEDORES, true)) {
                    continue;
                }
                $norm = self::normalizar($cat->name);
                if ($norm === '') {
                    continue;
                }
                if (preg_match(self::PADRES_DJ, Str::lower(Str::ascii($cat->name))) && $this->tieneHijas($id)) {
                    continue; // es la categoría "DJs" que agrupa a los DJs, no un DJ
                }
                if (isset($nombresDj[$norm])) {
                    $resultado[$id] = 'se llama igual que un DJ del atributo "DJ"';

                    continue;
                }
                if (self::pareceGenero($cat->name)) {
                    continue;
                }
                if ($padre = $this->ancestroDj($id)) {
                    $resultado[$id] = "está dentro de la categoría «{$padre}»";

                    continue;
                }
                $conCarpeta = 0;
                $coinciden = 0;
                foreach ($porCategoria[$id] ?? [] as $producto) {
                    $carpeta = self::carpetaDj($archivos[$producto]['archivo'] ?? null);
                    if ($carpeta === null) {
                        continue;
                    }
                    $conCarpeta++;
                    if (self::coincide($carpeta, $norm)) {
                        $coinciden++;
                    }
                }
                if ($coinciden > 0 && $coinciden >= 0.5 * $conCarpeta) {
                    $resultado[$id] = "sus archivos están en la carpeta /dj/ de ese DJ ({$coinciden} de {$conCarpeta})";
                }
            }

            return $resultado;
        })();
    }

    /** ¿Es la categoría que agrupa a los DJs ("DJs", "Remixers"…), no un DJ ni un género? */
    public function esGrupoDjs(int $termId): bool
    {
        $c = $this->terminos('product_cat')[$termId] ?? null;

        return $c && preg_match(self::PADRES_DJ, Str::lower(Str::ascii($c->name))) && $this->tieneHijas($termId);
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

    /** Primera categoría del producto que es un género (ni contenedor ni DJ). */
    public function categoriaGenero(int $producto): ?int
    {
        $categorias = $this->terminos('product_cat');
        $djCats = $this->categoriasDj();
        foreach ($this->relaciones('product_cat')[$producto] ?? [] as $cat) {
            $c = $categorias[$cat] ?? null;
            if ($c && ! in_array($c->slug, self::CONTENEDORES, true) && ! isset($djCats[$cat])
                && ! (preg_match(self::PADRES_DJ, Str::lower(Str::ascii($c->name))) && $this->tieneHijas($cat))) {
                return $cat;
            }
        }

        return null;
    }

    // ------------------------------------------------------------------
    // DJs en Laravel
    // ------------------------------------------------------------------

    /**
     * Crea (o encuentra) en Laravel los DJs que vienen como categoría y los
     * agrega a $indice. Devuelve term_id de la categoría => dj_id. Con
     * $simular no guarda nada (los nuevos quedan como "nuevo:<term_id>").
     *
     * @return array{0: array<int,int|string>, 1: array<int,string>} mapa y nombres de los DJs nuevos
     */
    public function djsDeCategorias(array &$indice, bool $simular = false): array
    {
        $mapa = [];
        $nuevos = [];
        foreach ($this->categoriasDj() as $termId => $motivo) {
            $cat = $this->terminos('product_cat')[$termId];
            $dj = Dj::where('wp_term_id', $termId)->first() ?? ($indice[self::normalizar($cat->name)] ?? null);
            if (! $dj) {
                $nuevos[$termId] = $cat->name;
                if ($simular) {
                    // Aún no existe: se registra para que las carpetas /dj/ también lo encuentren.
                    $mapa[$termId] = 'nuevo:' . $termId;
                    $indice[self::normalizar($cat->name)] ??= (object) ['id' => 'nuevo:' . $termId, 'name' => $cat->name];

                    continue;
                }
                $dj = Dj::create([
                    'name'       => $cat->name,
                    'slug'       => self::slugLibre($cat->slug ?: Str::slug($cat->name)),
                    'bio'        => trim((string) $cat->description) ?: null,
                    'image_url'  => $this->fotoCategoria($termId),
                    'wp_term_id' => $termId,
                    'active'     => true,
                ]);
                $indice[self::normalizar($dj->name)] = $dj;
            } elseif (! $simular && ! $dj->image_url && ($foto = $this->fotoCategoria($termId))) {
                $dj->update(['image_url' => $foto]);
            }
            $mapa[$termId] = $dj->id;
        }

        return [$mapa, $nuevos];
    }

    /** DJ de Laravel para el origen de un producto (null si no hay o no existe). */
    public static function djPara(?array $origen, array $mapaCategorias, array &$indice, bool $crear = false, array $mapaPaDj = []): int|string|null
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
            if (isset($indice[$norm])) {
                return $indice[$norm]->id;
            }
            if (! $crear || $norm === '') {
                return $norm === '' ? null : 'nuevo:' . $valor;
            }
            $dj = Dj::create(['name' => $valor, 'slug' => self::slugLibre(Str::slug($valor)), 'active' => true]);
            $indice[$norm] = $dj;

            return $dj->id;
        }
        // Carpeta: solo se asigna a un DJ que ya existe (coincidencia exacta o más larga).
        $mejor = null;
        $largo = 0;
        foreach ($indice as $norm => $dj) {
            if (self::coincide($valor, $norm) && strlen($norm) > $largo) {
                $mejor = $dj;
                $largo = strlen($norm);
            }
        }

        return $mejor?->id;
    }

    /** term_id de pa_dj => dj_id (por wp_term_id o, si no, por nombre). */
    public function mapaPaDj(array $indice): array
    {
        $mapa = Dj::whereNotNull('wp_term_id')->pluck('id', 'wp_term_id')->all();
        $resultado = [];
        foreach ($this->terminos('pa_dj') as $t) {
            $resultado[$t->term_id] = $mapa[$t->term_id] ?? ($indice[self::normalizar($t->name)] ?? null)?->id;
        }

        return array_filter($resultado);
    }

    /** nombre normalizado => Dj (también por slug). */
    public static function indiceDjs(): array
    {
        $indice = [];
        foreach (Dj::all() as $dj) {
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
