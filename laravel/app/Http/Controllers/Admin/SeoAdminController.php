<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Dj;
use App\Models\Page;
use App\Models\Playlist;
use App\Models\Setting;
use App\Support\Seo;
use App\Support\SeoAnalisis;
use Illuminate\Http\Request;

/**
 * Módulo SEO: identidad del sitio y formato de títulos, palabras clave,
 * imagen al compartir, redes sociales, indexación, SEO de cada página y
 * de cada sección fija, conexión con Google Analytics y Search Console,
 * medidor SEO y recomendaciones.
 */
class SeoAdminController extends Controller
{
    public function index()
    {
        $ajustes = Seo::ajustes();

        $paginas = Page::orderBy('title_es')->get()
            ->map(fn (Page $p) => ['page' => $p, 'seo' => SeoAnalisis::analizar($p)]);

        $secciones = [];
        foreach ($this->automaticos() as $clave => $auto) {
            $guardado = $ajustes['secciones'][$clave] ?? [];
            $ejemplo = $auto['ejemplo'] ?? [];
            $efectivo = fn (string $campo) => strtr(trim((string) ($guardado[$campo . '_es'] ?? '')) ?: (string) ($auto[$campo] ?? ''), $ejemplo);
            $descPropia = $efectivo('desc');
            $secciones[$clave] = Seo::SECCIONES[$clave] + [
                'guardado' => $guardado,
                'auto'     => $auto,
                'seo'      => SeoAnalisis::basico(
                    $efectivo('titulo'),
                    $descPropia !== '' ? $descPropia : $ajustes['desc_es'],
                    $efectivo('keywords') ?: $ajustes['keywords_es'],
                    $descPropia === '' && $ajustes['desc_es'] !== ''
                ),
                'titulo'   => Seo::formatear($efectivo('titulo'), $ajustes),
                'desc'     => $efectivo('desc'),
            ];
        }

        $todos = $paginas->pluck('seo.puntos')->merge(collect($secciones)->pluck('seo.puntos'));

        return view('admin.seo.index', [
            'ajustes'   => $ajustes,
            'paginas'   => $paginas,
            'secciones' => $secciones,
            'promedio'  => $todos->count() ? (int) round($todos->avg()) : 0,
            'ga4'       => (string) Setting::get('ga4_id', ''),
            'gsc'       => (string) Setting::get('gsc_verification', ''),
            'sitio'     => $this->revisionSitio($paginas, $ajustes),
        ]);
    }

    /** Ajustes generales: identidad, textos por defecto, imagen, redes, indexación y Google. */
    public function update(Request $request)
    {
        $data = $request->validate([
            'ga4_id'             => ['nullable', 'string', 'max:600'],
            'gsc_verification'   => ['nullable', 'string', 'max:600'],
            'seo_sitio_nombre'   => ['nullable', 'string', 'max:80'],
            'seo_formato_titulo' => ['nullable', 'string', 'max:80'],
            'seo_desc_es'        => ['nullable', 'string', 'max:300'],
            'seo_desc_en'        => ['nullable', 'string', 'max:300'],
            'seo_keywords_es'    => ['nullable', 'string', 'max:500'],
            'seo_keywords_en'    => ['nullable', 'string', 'max:500'],
            'seo_og_image'       => ['nullable', 'url', 'max:2000'],
            'imagen'             => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'quitar_imagen'      => ['nullable'],
            'social'             => ['nullable', 'array'],
            'social.*'           => ['nullable', 'string', 'max:300'],
        ], [
            'seo_og_image.url' => 'La imagen al compartir debe ser una dirección completa (https://...).',
            'social.*.url'     => 'Los perfiles sociales deben ser direcciones completas (https://...).',
        ]);

        // Analytics: acepta el ID (G-XXXXXXX) o el fragmento completo de gtag.
        $ga = trim((string) ($data['ga4_id'] ?? ''));
        if ($ga !== '') {
            if (! preg_match('/G-[A-Z0-9]{4,}/i', $ga, $m)) {
                return back()->withErrors(['ga4_id' => 'No encontré un ID de Google Analytics válido (debe verse como G-XXXXXXXXXX).'])->withInput();
            }
            $ga = strtoupper($m[0]);
        }

        // Search Console: acepta el código o la etiqueta <meta> completa.
        $gsc = trim((string) ($data['gsc_verification'] ?? ''));
        if (preg_match('/content=["\']([^"\']+)["\']/i', $gsc, $m)) {
            $gsc = $m[1];
        }
        $gsc = trim(strip_tags($gsc));

        $formato = trim((string) ($data['seo_formato_titulo'] ?? ''));
        if ($formato !== '' && ! str_contains($formato, '{titulo}')) {
            return back()->withErrors(['seo_formato_titulo' => 'El formato del título debe incluir {titulo}.'])->withInput();
        }

        Setting::set('ga4_id', $ga);
        Setting::set('gsc_verification', $gsc);
        Setting::set('seo_sitio_nombre', trim((string) ($data['seo_sitio_nombre'] ?? '')));
        Setting::set('seo_formato_titulo', $formato);
        Setting::set('seo_desc_es', trim((string) ($data['seo_desc_es'] ?? '')));
        Setting::set('seo_desc_en', trim((string) ($data['seo_desc_en'] ?? '')));
        Setting::set('seo_keywords_es', implode(', ', Seo::listaKeywords($data['seo_keywords_es'] ?? '')));
        Setting::set('seo_keywords_en', implode(', ', Seo::listaKeywords($data['seo_keywords_en'] ?? '')));
        Setting::set('seo_indexar', $request->boolean('seo_indexar') ? '1' : '0');

        $social = [];
        foreach (['instagram', 'facebook', 'youtube', 'tiktok', 'facebook_perfil', 'whatsapp'] as $red) {
            $url = trim((string) ($data['social'][$red] ?? ''));
            if ($url === '') {
                continue;
            }
            // WhatsApp: acepta el número (con indicativo) o un enlace wa.me.
            if ($red === 'whatsapp' && ! str_starts_with($url, 'http')) {
                $digitos = preg_replace('/\D+/', '', $url);
                if (strlen($digitos) < 8) {
                    return back()->withErrors(['social.whatsapp' => 'Escribe el número de WhatsApp con indicativo del país, ej: +57 300 123 4567.'])->withInput();
                }
                $url = 'https://wa.me/' . $digitos;
            }
            if (! filter_var($url, FILTER_VALIDATE_URL)) {
                return back()->withErrors(["social.{$red}" => 'Los perfiles sociales deben ser direcciones completas (https://...).'])->withInput();
            }
            $social[$red] = $url;
        }
        Setting::set('seo_social', json_encode($social, JSON_UNESCAPED_SLASHES));

        if ($request->boolean('quitar_imagen')) {
            Setting::set('seo_og_image', '');
        } elseif ($request->hasFile('imagen')) {
            $archivo = $request->file('imagen');
            $ruta = $archivo->storeAs('sitio', 'compartir-' . time() . '.' . strtolower($archivo->getClientOriginalExtension()), 'media');
            Setting::set('seo_og_image', rtrim(config('filesystems.disks.media.url'), '/') . '/' . $ruta);
        } else {
            Setting::set('seo_og_image', trim((string) ($data['seo_og_image'] ?? '')));
        }

        return redirect(route('admin.seo') . '#general')->with('status', 'Configuración SEO guardada.');
    }

    /** SEO de las secciones fijas y de las plantillas de DJs y playlists. */
    public function secciones(Request $request)
    {
        $request->validate([
            'sec'     => ['nullable', 'array'],
            'sec.*.*' => ['nullable', 'string', 'max:500'],
        ]);

        $guardar = [];
        foreach (array_keys(Seo::SECCIONES) as $clave) {
            $fila = [];
            foreach (['titulo', 'desc', 'keywords'] as $campo) {
                foreach (['es', 'en'] as $idioma) {
                    $valor = trim((string) $request->input("sec.{$clave}.{$campo}_{$idioma}", ''));
                    if ('keywords' === $campo) {
                        $valor = implode(', ', Seo::listaKeywords($valor));
                    }
                    if ($valor !== '') {
                        $fila["{$campo}_{$idioma}"] = mb_substr($valor, 0, 'titulo' === $campo ? 190 : 300);
                    }
                }
            }
            if ($fila) {
                $guardar[$clave] = $fila;
            }
        }
        Setting::set('seo_secciones', json_encode($guardar, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return redirect(route('admin.seo') . '#secciones')->with('status', 'SEO de las secciones guardado.');
    }

    /** Edición rápida del SEO de una página del constructor. */
    public function pagina(Request $request, Page $page)
    {
        $data = $request->validate([
            'seo_title_es'       => ['nullable', 'string', 'max:190'],
            'seo_title_en'       => ['nullable', 'string', 'max:190'],
            'seo_description_es' => ['nullable', 'string', 'max:300'],
            'seo_description_en' => ['nullable', 'string', 'max:300'],
            'seo_keywords_es'    => ['nullable', 'string', 'max:255'],
            'seo_keywords_en'    => ['nullable', 'string', 'max:255'],
            'og_image'           => ['nullable', 'string', 'max:500'],
        ]);
        foreach (['seo_keywords_es', 'seo_keywords_en'] as $k) {
            $data[$k] = implode(', ', Seo::listaKeywords($data[$k] ?? '')) ?: null;
        }
        $data['noindex'] = $request->boolean('noindex');
        $page->update($data);

        $puntos = SeoAnalisis::analizar($page->fresh())['puntos'];

        return redirect(route('admin.seo') . '#pag-' . $page->id)
            ->with('status', "SEO de «{$page->title_es}» guardado: {$puntos}/100.");
    }

    /**
     * Título, descripción y palabras clave que cada sección usa si no se
     * configura nada (en español), con un ejemplo para las plantillas.
     */
    private function automaticos(): array
    {
        $es = fn (string $k) => __('messages.' . $k, [], 'es');
        $dj = Dj::where('active', true)->first();
        $playlist = Playlist::first();

        // Si la portada o el listado de DJs son páginas del constructor, sus datos SEO son los automáticos.
        $dePagina = fn (?Page $p, array $sino) => $p
            ? ['titulo' => $p->seo_title_es ?: $p->title_es, 'desc' => (string) $p->seo_description_es, 'keywords' => (string) $p->seo_keywords_es, 'portada' => $p]
            : $sino;
        $portada = Page::where('id', (int) Setting::get('home_page_id', 0))->where('active', true)->first();
        $paginaDjs = Page::where('slug', 'djs')->where('active', true)->get()->first(fn (Page $p) => $p->hasBlocks());

        return [
            'inicio'    => $dePagina($portada, ['titulo' => 'Prodeejay Remix — ' . $es('hero_title'), 'desc' => $es('hero_text')]),
            'musica'    => ['titulo' => $es('new_releases')],
            'packs'     => ['titulo' => $es('packs')],
            'videos'    => ['titulo' => $es('videos')],
            'sets'      => ['titulo' => $es('sets')],
            'djs'       => $dePagina($paginaDjs, ['titulo' => $es('our_djs')]),
            'planes'    => ['titulo' => $es('membership_plans')],
            'playlists' => ['titulo' => 'Playlists'],
            'dj'        => ['titulo' => '{nombre}', 'desc' => (string) ($dj?->bio ?? ''), 'ejemplo' => ['{nombre}' => $dj?->name ?? 'DJ Ejemplo']],
            'playlist'  => ['titulo' => '{nombre}', 'desc' => (string) ($playlist?->description ?? ''), 'ejemplo' => ['{nombre}' => $playlist?->name ?? 'Playlist de ejemplo']],
        ];
    }

    /** Revisión general del sitio con recomendaciones accionables. */
    private function revisionSitio($paginas, array $ajustes): array
    {
        $sitio = [];

        $sitio[] = [$ajustes['indexar'] ? 'ok' : 'mal', $ajustes['indexar']
            ? 'Google puede indexar el sitio (robots.txt y etiquetas robots lo permiten).'
            : 'El sitio está OCULTO para Google: activa "Permitir que Google indexe el sitio" en la pestaña General cuando quieras posicionarlo.'];

        $https = str_starts_with((string) config('app.url'), 'https://');
        $sitio[] = [$https ? 'ok' : 'mal', $https
            ? 'El sitio usa HTTPS.'
            : 'El sitio aún no usa HTTPS con dominio propio. Es el factor más importante pendiente: conecta el dominio con certificado SSL y actualiza APP_URL.'];

        $ga = (string) Setting::get('ga4_id', '');
        $sitio[] = [$ga !== '' ? 'ok' : 'medio', $ga !== ''
            ? "Google Analytics conectado ({$ga}): el código de medición se incluye en todas las páginas."
            : 'Google Analytics sin conectar: crea una propiedad GA4 en analytics.google.com y pega el ID de medición (G-XXXXXXXXXX) en la pestaña Google.'];

        $gsc = (string) Setting::get('gsc_verification', '');
        $sitio[] = [$gsc !== '' ? 'ok' : 'medio', $gsc !== ''
            ? 'Google Search Console conectado: la etiqueta de verificación se incluye en todas las páginas.'
            : 'Google Search Console sin conectar: añade tu propiedad en search.google.com/search-console, elige "Etiqueta HTML" y pega el código en la pestaña Google.'];

        $sitio[] = ['ok', 'El sitemap (/sitemap.xml) y el robots.txt se generan solos. Envía el sitemap en Search Console → Sitemaps.'];

        $sitio[] = [$ajustes['desc_es'] !== '' ? 'ok' : 'medio', $ajustes['desc_es'] !== ''
            ? 'Hay una meta descripción por defecto para lo que no tenga la suya.'
            : 'Define una meta descripción por defecto en la pestaña General: se usa donde no haya una propia.'];

        $sitio[] = [$ajustes['keywords_es'] !== '' ? 'ok' : 'medio', $ajustes['keywords_es'] !== ''
            ? 'Hay palabras clave generales del sitio.'
            : 'Escribe las palabras clave generales del sitio en la pestaña General (p. ej. "remixes para dj, packs para dj, música para dj").'];

        $sitio[] = [$ajustes['social'] ? 'ok' : 'medio', $ajustes['social']
            ? 'Los perfiles sociales están vinculados: Google los asocia a tu marca.'
            : 'Añade tus redes sociales (Instagram, Facebook, YouTube…) en la pestaña General: Google las asocia a tu marca en los resultados.'];

        $sinDesc = $paginas->filter(fn ($fila) => $fila['page']->active && trim((string) $fila['page']->seo_description_es) === '')->count();
        $sitio[] = [$sinDesc === 0 ? 'ok' : 'medio', $sinDesc === 0
            ? 'Todas las páginas publicadas tienen meta descripción.'
            : "{$sinDesc} página(s) publicada(s) sin meta descripción propia. Complétalas en la pestaña Páginas."];

        $sinKw = $paginas->filter(fn ($fila) => $fila['page']->active && trim((string) $fila['page']->seo_keywords_es) === '')->count();
        $sitio[] = [$sinKw === 0 ? 'ok' : 'medio', $sinKw === 0
            ? 'Todas las páginas publicadas tienen palabra clave principal.'
            : "{$sinKw} página(s) publicada(s) sin palabra clave principal. Defínelas en la pestaña Páginas."];

        return $sitio;
    }
}
