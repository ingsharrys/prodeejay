<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\CheckoutPageController;
use App\Http\Controllers\Controller;
use App\Models\Dj;
use App\Models\Genre;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\Track;
use App\Support\Textos;
use App\Support\TrackApi;
use Illuminate\Http\Request;

/** Catálogo público para la app móvil: música, DJs, géneros y planes. */
class CatalogApiController extends Controller
{
    /** Configuración general que la app necesita al arrancar. */
    public function config()
    {
        $metodos = CheckoutPageController::metodos();

        return response()->json([
            'nombre'  => config('app.name', 'Prodeejay Remix'),
            'logo'    => Setting::get('logo_url') ?: null,
            'google'  => config('services.google.web_client_id') ?: null,
            // Compras dentro de la app (Apple / Google); null = la app usa los pagos web.
            'tienda'  => \App\Support\TiendaApp::paraApp(),
            'metodos' => collect($metodos)->map(fn ($m, $clave) => [
                'clave'  => $clave,
                'titulo' => \Illuminate\Support\Facades\Lang::has("movil.pago.{$clave}") ? __("movil.pago.{$clave}") : $m['titulo'],
                'tax'    => (float) $m['tax'],
            ])->values(),
        ]);
    }

    /**
     * Textos de la app en un idioma (originales + lo editado en el
     * administrador). Si falta alguno en inglés se usa el español.
     */
    public function textos(Request $request)
    {
        $idioma = in_array($request->query('idioma'), array_keys(Textos::IDIOMAS), true) ? $request->query('idioma') : 'es';
        $textos = array_merge(Textos::grupo('es', 'movil'), Textos::grupo($idioma, 'movil'));

        return response()->json([
            'idioma' => $idioma,
            'version' => md5(json_encode($textos)),
            'textos' => $textos,
        ]);
    }

    public function catalogo(Request $request)
    {
        $tracks = Track::active()
            ->with(['dj', 'genre'])
            ->search($request->query('q'))
            ->when(in_array($request->query('tipo'), ['audio', 'video', 'pack', 'set'], true),
                fn ($q) => $q->where('type', $request->query('tipo')))
            ->when($request->query('genero'), fn ($q, $slug) => $q->whereHas('genre', fn ($g) => $g->where('slug', $slug)))
            ->when($request->query('dj'), fn ($q, $id) => $q->where('dj_id', (int) $id))
            ->latest('released_at')
            ->paginate(30);

        $compradas = $this->compradas($request);

        return response()->json([
            'pagina'  => $tracks->currentPage(),
            'paginas' => $tracks->lastPage(),
            'total'   => $tracks->total(),
            'tracks'  => $tracks->getCollection()->map(fn ($t) => $this->trackJson($t, $compradas))->values(),
        ]);
    }

    public function generos()
    {
        return response()->json([
            'generos' => Genre::withCount('tracks')->whereHas('tracks')->orderBy('name')
                ->get()->map(fn ($g) => ['slug' => $g->slug, 'nombre' => $g->name, 'tracks' => $g->tracks_count])->values(),
        ]);
    }

    public function djs()
    {
        return response()->json([
            'djs' => Dj::where('active', true)->withCount('tracks')->whereHas('tracks')->orderByDesc('tracks_count')
                ->get()->map(fn ($d) => ['id' => $d->id, 'nombre' => $d->name, 'foto' => $d->image_url ?: null, 'tracks' => $d->tracks_count])->values(),
        ]);
    }

    public function dj(Request $request, Dj $dj)
    {
        abort_unless($dj->active, 404);

        $tracks = $dj->tracks()->active()->with(['dj', 'genre'])->latest('released_at')->paginate(30);
        $compradas = $this->compradas($request);

        return response()->json([
            'dj'      => ['id' => $dj->id, 'nombre' => $dj->name, 'foto' => $dj->image_url ?: null, 'bio' => $dj->bio ?? null],
            'pagina'  => $tracks->currentPage(),
            'paginas' => $tracks->lastPage(),
            'tracks'  => $tracks->getCollection()->map(fn ($t) => $this->trackJson($t, $compradas))->values(),
        ]);
    }

    public function planes()
    {
        return response()->json([
            'planes' => Plan::where('active', true)->orderBy('price')
                ->get()->map(fn ($p) => [
                    'id'        => $p->id,
                    'nombre'    => $p->name,
                    'precio'    => (float) $p->price,
                    'descargas' => (int) $p->downloads_per_month,
                ])->values(),
        ]);
    }

    /** Tracks que el usuario autenticado ya tiene (si hay token). */
    private function compradas(Request $request)
    {
        return TrackApi::biblioteca($request->user('sanctum'));
    }

    private function trackJson(Track $t, $compradas): array
    {
        return TrackApi::json($t, $compradas);
    }
}
