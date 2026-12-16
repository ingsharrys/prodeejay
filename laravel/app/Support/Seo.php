<?php

namespace App\Support;

use App\Models\Page;
use App\Models\Setting;

/**
 * SEO de cada respuesta: las vistas indican qué se está mostrando
 * (una sección fija, una página del constructor, un DJ…) y el layout
 * pide aquí el título, la descripción, las palabras clave, robots,
 * Open Graph y los datos estructurados, aplicando lo configurado en
 * Administración → SEO.
 */
class Seo
{
    /**
     * Secciones del sitio con SEO editable. Las marcadas como plantilla
     * se repiten (una por DJ o playlist) y aceptan variables.
     */
    public const SECCIONES = [
        'inicio'    => ['nombre' => 'Inicio (portada)', 'ruta' => '/'],
        'musica'    => ['nombre' => 'Música · Últimos lanzamientos', 'ruta' => '/musica'],
        'packs'     => ['nombre' => 'Música · Packs', 'ruta' => '/musica/pack'],
        'videos'    => ['nombre' => 'Música · Videos', 'ruta' => '/musica/video'],
        'sets'      => ['nombre' => 'Música · Sets', 'ruta' => '/musica/set'],
        'djs'       => ['nombre' => 'Listado de DJs', 'ruta' => '/djs'],
        'planes'    => ['nombre' => 'Planes de membresía', 'ruta' => '/planes'],
        'playlists' => ['nombre' => 'Listado de playlists', 'ruta' => '/playlists'],
        'dj'        => ['nombre' => 'Página de cada DJ', 'ruta' => '/dj/…', 'plantilla' => true],
        'playlist'  => ['nombre' => 'Página de cada playlist', 'ruta' => '/playlist/…', 'plantilla' => true],
    ];

    /** Rutas privadas que nunca deben aparecer en Google. */
    private const PRIVADAS = [
        'cart.*', 'checkout*', 'account', 'login', 'register', 'password.*', 'profile*',
        'dj.panel*', 'subscribe*', 'billing', 'paypal.*', 'square.*', 'download',
    ];

    private ?string $seccion = null;

    /** @var array<string, string> */
    private array $vars = [];

    private ?Page $pagina = null;

    private ?string $imagen = null;

    private bool $ocultar = false;

    public static function actual(): self
    {
        return app(self::class);
    }

    /** La vista muestra una sección fija (o una plantilla con variables, p. ej. {nombre}). */
    public function seccion(string $clave, array $vars = [], ?string $imagen = null): self
    {
        $this->seccion = $clave;
        $this->vars = array_map(fn ($v) => (string) $v, $vars);
        if ($imagen) {
            $this->imagen = $imagen;
        }

        return $this;
    }

    /** La vista muestra una página del constructor. */
    public function pagina(Page $page): self
    {
        $this->pagina = $page;
        if ($page->og_image) {
            $this->imagen = $page->og_image;
        }
        if ($page->noindex) {
            $this->ocultar = true;
        }

        return $this;
    }

    /** Excluye esta respuesta de los buscadores. */
    public function ocultar(): self
    {
        $this->ocultar = true;

        return $this;
    }

    // ------------------------------------------------------------------
    // Ajustes guardados en Administración → SEO
    // ------------------------------------------------------------------

    /** @return array<string, mixed> */
    public static function ajustes(): array
    {
        static $cache = null;
        if (null !== $cache) {
            return $cache;
        }

        try {
            $g = fn (string $k, $d = '') => Setting::get($k, $d);
            $cache = [
                'sitio'       => trim((string) $g('seo_sitio_nombre', '')) ?: self::nombrePorDefecto(),
                'formato'     => trim((string) $g('seo_formato_titulo', '')) ?: '{titulo} — {sitio}',
                'desc_es'     => (string) $g('seo_desc_es'),
                'desc_en'     => (string) $g('seo_desc_en'),
                'keywords_es' => (string) $g('seo_keywords_es'),
                'keywords_en' => (string) $g('seo_keywords_en'),
                'imagen'      => (string) $g('seo_og_image'),
                'indexar'     => '0' !== (string) $g('seo_indexar', '1'),
                'social'      => self::json((string) $g('seo_social', '')),
                'secciones'   => self::json((string) $g('seo_secciones', '')),
                'logo'        => (string) $g('logo_url'),
            ];
        } catch (\Throwable) {
            $cache = [
                'sitio' => self::nombrePorDefecto(), 'formato' => '{titulo} — {sitio}',
                'desc_es' => '', 'desc_en' => '', 'keywords_es' => '', 'keywords_en' => '', 'imagen' => '',
                'indexar' => true, 'social' => [], 'secciones' => [], 'logo' => '',
            ];
        }

        return $cache;
    }

    /** Nombre del sitio si no se configuró (APP_NAME, salvo el genérico "Laravel"). */
    private static function nombrePorDefecto(): string
    {
        $nombre = trim((string) config('app.name'));

        return ('' === $nombre || 'Laravel' === $nombre) ? 'Prodeejay Remix' : $nombre;
    }

    private static function json(string $valor): array
    {
        $datos = json_decode($valor, true);

        return is_array($datos) ? $datos : [];
    }

    private static function idioma(): string
    {
        return app()->getLocale() === 'en' ? 'en' : 'es';
    }

    /** Valor de la sección configurada en el administrador, en el idioma actual. */
    private function deSeccion(string $campo): string
    {
        if (null === $this->seccion) {
            return '';
        }
        $s = self::ajustes()['secciones'][$this->seccion] ?? [];
        // Sin respaldo al español: en inglés, lo automático (textos del sitio en inglés) es mejor.
        $valor = trim((string) ($s[$campo . '_' . self::idioma()] ?? ''));

        return $this->reemplazar($valor);
    }

    private function reemplazar(string $texto): string
    {
        $vars = $this->vars + ['sitio' => self::ajustes()['sitio']];
        foreach ($vars as $k => $v) {
            $texto = str_replace('{' . $k . '}', $v, $texto);
        }

        return trim($texto);
    }

    // ------------------------------------------------------------------
    // Lo que imprime el layout
    // ------------------------------------------------------------------

    /** Título final de la pestaña y de Google. */
    public function titulo(string $deLaVista = ''): string
    {
        $titulo = $this->deSeccion('titulo');
        if ('' === $titulo && $this->pagina) {
            $titulo = $this->pagina->seoTitle() ?: $this->pagina->title();
        }
        if ('' === $titulo) {
            $titulo = trim($deLaVista);
        }

        return self::formatear($titulo);
    }

    /** Aplica el formato "{titulo} — {sitio}" salvo que el título ya incluya el nombre del sitio. */
    public static function formatear(string $titulo, ?array $ajustes = null): string
    {
        $a = $ajustes ?? self::ajustes();
        $titulo = trim($titulo);
        if ('' === $titulo) {
            return $a['sitio'];
        }
        if (str_contains(mb_strtolower($titulo), mb_strtolower($a['sitio']))) {
            return $titulo;
        }

        return str_replace(['{titulo}', '{sitio}'], [$titulo, $a['sitio']], $a['formato']);
    }

    public function descripcion(string $deLaVista = ''): string
    {
        $desc = $this->deSeccion('desc');
        if ('' === $desc && $this->pagina) {
            $desc = $this->pagina->seoDescription();
        }
        if ('' === $desc) {
            $desc = trim($deLaVista);
        }
        if ('' === $desc) {
            $desc = (string) self::ajustes()['desc_' . self::idioma()] ?: (string) self::ajustes()['desc_es'];
        }
        $desc = trim(preg_replace('/\s+/', ' ', strip_tags($desc)));

        return mb_strlen($desc) > 300 ? rtrim(mb_substr($desc, 0, 297)) . '…' : $desc;
    }

    public function keywords(string $deLaVista = ''): string
    {
        $kw = $this->deSeccion('keywords');
        if ('' === $kw && $this->pagina) {
            $kw = $this->pagina->seoKeywords();
        }
        if ('' === $kw) {
            $kw = trim($deLaVista);
        }
        if ('' === $kw) {
            $kw = (string) self::ajustes()['keywords_' . self::idioma()] ?: (string) self::ajustes()['keywords_es'];
        }

        return implode(', ', self::listaKeywords($kw));
    }

    /** @return array<int, string> palabras clave limpias y sin repetir */
    public static function listaKeywords(?string $texto): array
    {
        $lista = [];
        foreach (preg_split('/[,\n;]+/', (string) $texto) as $k) {
            $k = trim(preg_replace('/\s+/', ' ', $k));
            if ('' !== $k && ! in_array(mb_strtolower($k), array_map('mb_strtolower', $lista), true)) {
                $lista[] = mb_substr($k, 0, 60);
            }
        }

        return array_slice($lista, 0, 15);
    }

    public function robots(): string
    {
        if (! self::ajustes()['indexar']) {
            return 'noindex,nofollow';
        }
        $ruta = request()->route();
        if ($this->ocultar || ($ruta && request()->routeIs(...self::PRIVADAS))) {
            return 'noindex,follow';
        }

        return 'index,follow,max-image-preview:large';
    }

    /** Imagen al compartir en redes (URL absoluta). */
    public function imagen(): string
    {
        $img = $this->imagen ?: self::ajustes()['imagen'] ?: asset('img/compartir.jpg');

        return str_starts_with($img, 'http') ? $img : url($img);
    }

    public function ogLocale(): string
    {
        return self::idioma() === 'en' ? 'en_US' : 'es_CO';
    }

    /** Datos estructurados (JSON-LD) de la organización y el sitio, solo en la portada. */
    public function jsonLd(): ?string
    {
        if (! request()->routeIs('home')) {
            return null;
        }
        $a = self::ajustes();
        // WhatsApp no es un perfil público: no va en "sameAs".
        $perfiles = array_values(array_filter(array_map('trim', array_map('strval', array_diff_key($a['social'], ['whatsapp' => 1])))));
        $org = [
            '@context' => 'https://schema.org',
            '@type'    => 'Organization',
            'name'     => $a['sitio'],
            'url'      => url('/'),
            'logo'     => $a['logo'] ?: asset('img/icono.png'),
        ];
        if ($perfiles) {
            $org['sameAs'] = $perfiles;
        }
        $web = [
            '@context'   => 'https://schema.org',
            '@type'      => 'WebSite',
            'name'       => $a['sitio'],
            'url'        => url('/'),
            'inLanguage' => ['es', 'en'],
        ];

        return json_encode([$org, $web], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
    }
}
