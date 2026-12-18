<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Dj;
use App\Models\Genre;
use App\Models\Track;
use App\Support\PreviewAuto;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class TrackAdminController extends Controller
{
    public function index(Request $request)
    {
        $sinPreview = $request->query('preview') === 'sin';

        $tracks = Track::with(['dj', 'genre'])
            ->search($request->query('q'))
            ->when($sinPreview, fn (Builder $q) => self::sinPreview($q))
            ->latest('created_at')
            ->paginate(30)
            ->withQueryString();

        return view('admin.tracks.index', [
            'tracks'     => $tracks,
            'sinPreview' => $sinPreview,
            'previews'   => self::resumenPreviews(),
        ]);
    }

    /** Tracks sin preview. */
    private static function sinPreview(Builder $q): Builder
    {
        return $q->where(fn (Builder $w) => $w->whereNull('preview_url')->orWhere('preview_url', ''));
    }

    /** Tracks sin preview que aún no se han intentado generar. */
    private static function pendientes(): Builder
    {
        return self::sinPreview(Track::query())
            ->whereNotNull('file_url')->where('file_url', '!=', '')
            ->whereNull('preview_auto_at');
    }

    /** Conteos para el panel de previews. */
    private static function resumenPreviews(): array
    {
        $sin = fn () => self::sinPreview(Track::query());

        return [
            'total'      => Track::count(),
            'sin'        => $sin()->count(),
            'pendientes' => self::pendientes()->count(),
            'errores'    => $sin()->where('preview_auto_info', 'like', 'error:%')->count(),
            'omitidos'   => $sin()->where(fn (Builder $w) => $w->where('preview_auto_info', 'like', 'omitido:%')
                ->orWhereNull('file_url')->orWhere('file_url', ''))->count(),
            'auto'       => Track::where('preview_url', 'like', '%/' . trim((string) config('musica.preview.carpeta', 'previews-auto'), '/') . '/%')->count(),
        ];
    }

    /**
     * Genera previews de los tracks pendientes, de a pocos por petición (para
     * no pasar el límite de tiempo de PHP); el navegador repite hasta terminar.
     */
    public function previewsLote(Request $request)
    {
        @set_time_limit(120);
        $inicio = microtime(true);
        $resultados = [];

        foreach (self::pendientes()->orderBy('id')->take(min(20, max(1, (int) $request->input('cantidad', 3))))->get() as $track) {
            $r = PreviewAuto::generar($track);
            $resultados[] = [
                'id'      => $track->id,
                'titulo'  => $track->title,
                'estado'  => $r['estado'],
                'mensaje' => $r['mensaje'],
                'editar'  => route('admin.tracks.edit', $track),
                'preview' => $r['url'] ?? null,
            ];
            // Margen para no pasar los 100 s de Cloudflare ni el límite de PHP.
            if (microtime(true) - $inicio > 20) {
                break;
            }
        }

        return response()->json(['resultados' => $resultados] + self::resumenPreviews());
    }

    /** Vuelve a intentar los que fallaron (p. ej. si el servidor del archivo estaba caído). */
    public function previewsReintentar()
    {
        $n = self::sinPreview(Track::query())->where('preview_auto_info', 'like', 'error:%')
            ->update(['preview_auto_at' => null]);

        return redirect()->route('admin.tracks', ['preview' => 'sin'])
            ->with('status', "{$n} track(s) listos para reintentar. Pulsa \"Generar previews\".");
    }

    /** Genera (o regenera) el preview de un track desde su formulario. */
    public function previewUno(Track $track)
    {
        if (trim((string) $track->preview_url) !== '' && ! PreviewAuto::esAutomatico($track->preview_url)) {
            return response()->json(['estado' => 'omitido', 'mensaje' => 'Este track ya tiene un preview propio; bórralo del campo y guarda si quieres uno automático.'], 422);
        }

        $r = PreviewAuto::generar($track);

        return response()->json($r, $r['estado'] === 'ok' ? 200 : 422);
    }

    public function create()
    {
        return view('admin.tracks.form', [
            'track'  => new Track(['type' => 'audio', 'price' => 1.99, 'active' => true]),
            'djs'    => Dj::orderBy('name')->get(),
            'genres' => Genre::orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['slug'] = $this->slugUnico($data['title']);
        $track = Track::create($data);

        return redirect()->route('admin.tracks')->with('status', 'Track creado.' . $this->previewAlGuardar($track));
    }

    public function edit(Track $track)
    {
        return view('admin.tracks.form', [
            'track'  => $track,
            'djs'    => Dj::orderBy('name')->get(),
            'genres' => Genre::orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, Track $track)
    {
        $archivoAntes = $track->file_url;
        $previewAntes = $track->preview_url;
        $track->update($this->validated($request));

        // Un preview automático que se cambió o quitó a mano se borra del disco;
        // si cambió el archivo completo, el automático ya no corresponde.
        if ($previewAntes !== $track->preview_url) {
            PreviewAuto::borrarArchivo($previewAntes);
        } elseif ($archivoAntes !== $track->file_url && PreviewAuto::esAutomatico($track->preview_url)) {
            PreviewAuto::borrarArchivo($track->preview_url);
            $track->update(['preview_url' => null]);
        }

        return redirect()->route('admin.tracks')->with('status', 'Track actualizado.' . $this->previewAlGuardar($track));
    }

    public function destroy(Track $track)
    {
        PreviewAuto::borrarArchivo($track->preview_url);
        $track->delete();

        return redirect()->route('admin.tracks')->with('status', 'Track eliminado.');
    }

    /** Si el track quedó sin preview pero tiene archivo MP3/WAV, se genera solo. */
    private function previewAlGuardar(Track $track): string
    {
        if (trim((string) $track->preview_url) !== '' || trim((string) $track->file_url) === '') {
            return '';
        }
        @set_time_limit(120);
        $r = PreviewAuto::generar($track);

        return match ($r['estado']) {
            'ok'    => ' Preview automático: ' . $r['mensaje'] . '.',
            'error' => ' No se pudo generar el preview automático (' . $r['mensaje'] . ').',
            default => '',
        };
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title'        => ['required', 'string', 'max:255'],
            'type'         => ['required', 'in:audio,video,pack,set'],
            'dj_id'        => ['nullable', 'exists:djs,id'],
            'genre_id'     => ['nullable', 'exists:genres,id'],
            'artist'       => ['nullable', 'string', 'max:255'],
            'bpm'          => ['nullable', 'string', 'max:20'],
            'preview_url'  => ['nullable', 'url', 'max:2000'],
            'file_url'     => ['nullable', 'url', 'max:2000'],
            'price'        => ['required', 'numeric', 'min:0'],
            'released_at'  => ['nullable', 'date'],
            'preview_file' => ['nullable', 'file', 'mimes:mp3,wav,ogg,m4a', 'max:51200'],   // 50 MB
            'archivo'      => ['nullable', 'file', 'mimes:mp3,wav,ogg,m4a,zip,mp4', 'max:512000'], // 500 MB
        ]);
        $data['active'] = $request->boolean('active');

        // Si se subió un archivo, su URL reemplaza al campo de texto.
        if ($url = $this->subirArchivo($request, 'preview_file', 'previews')) {
            $data['preview_url'] = $url;
        }
        if ($url = $this->subirArchivo($request, 'archivo', 'tracks')) {
            $data['file_url'] = $url;
        }
        unset($data['preview_file'], $data['archivo']);

        return $data;
    }

    /**
     * Guarda un archivo subido en el disco "media" y devuelve su URL pública.
     */
    private function subirArchivo(Request $request, string $campo, string $carpeta): ?string
    {
        if (! $request->hasFile($campo)) {
            return null;
        }

        $archivo = $request->file($campo);
        $nombre  = pathinfo($archivo->getClientOriginalName(), PATHINFO_FILENAME);
        $nombre  = Str::slug(Str::limit($nombre, 100, '')) . '-' . time() . '.' . strtolower($archivo->getClientOriginalExtension());

        $ruta = $archivo->storeAs($carpeta . '/' . date('Y/m'), $nombre, 'media');

        return rtrim(config('filesystems.disks.media.url'), '/') . '/' . $ruta;
    }

    private function slugUnico(string $titulo): string
    {
        $base = Str::slug(Str::limit($titulo, 180, ''));
        $slug = $base !== '' ? $base : 'track';
        $n = 1;
        while (Track::where('slug', $slug)->exists()) {
            $slug = $base . '-' . (++$n);
        }

        return $slug;
    }
}
