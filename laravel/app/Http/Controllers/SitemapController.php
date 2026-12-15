<?php

namespace App\Http\Controllers;

use App\Models\Dj;
use App\Models\Page;
use App\Models\Playlist;

/** Sitemap XML y robots.txt para los buscadores (se envían en Google Search Console). */
class SitemapController extends Controller
{
    public function index()
    {
        $urls = [
            url('/'),
            route('player'),
            route('player.type', 'audio'),
            route('player.type', 'pack'),
            route('player.type', 'set'),
            route('player.type', 'video'),
            route('djs'),
            route('plans'),
            route('playlists'),
        ];

        // La página de portada ya está en "/" (no se repite con su slug).
        $portada = (int) \App\Models\Setting::get('home_page_id', 0);
        foreach (Page::where('active', true)->where('noindex', false)->where('id', '!=', $portada)->get() as $pagina) {
            $urls[] = url('/' . $pagina->slug);
        }
        foreach (Dj::where('active', true)->whereHas('tracks')->get() as $dj) {
            $urls[] = route('djs.show', $dj);
        }
        foreach (Playlist::whereHas('tracks')->get() as $playlist) {
            $urls[] = route('playlists.show', $playlist);
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach (array_unique($urls) as $u) {
            $xml .= '  <url><loc>' . e($u) . '</loc></url>' . "\n";
        }
        $xml .= '</urlset>';

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    /** robots.txt: permite el sitio público, bloquea las zonas privadas y anuncia el sitemap. */
    public function robots()
    {
        if (! \App\Support\Seo::ajustes()['indexar']) {
            $txt = "User-agent: *\nDisallow: /\n";
        } else {
            $privadas = ['/admin', '/carrito', '/pagar', '/finalizar-compra', '/mi-cuenta', '/perfil',
                '/panel-dj', '/descargar/', '/facturacion', '/suscribirme/', '/pago-exitoso', '/restablecer', '/api/'];
            $txt = "User-agent: *\n";
            foreach ($privadas as $ruta) {
                $txt .= "Disallow: {$ruta}\n";
            }
            $txt .= "\nSitemap: " . route('sitemap') . "\n";
        }

        return response($txt, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
