<?php

namespace App\Console\Commands;

use App\Models\Dj;
use App\Models\Genre;
use App\Models\Track;
use App\Support\ArchivosLocales;
use App\Support\Musica;
use App\Support\PreviewAuto;
use App\Support\WpCatalogo;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Analiza el catálogo de WordPress (sin datos de clientes), lo compara con
 * Laravel y corrige lo que la importación hizo mal.
 *
 *   php artisan wp:analizar                         (informe y plan, no cambia nada)
 *   php artisan wp:analizar --aplicar               (aplica las correcciones)
 *   php artisan wp:analizar --es-dj="tom gasco"     (esa categoría es un DJ)
 *   php artisan wp:analizar --no-es-dj="Transitions"
 *   php artisan wp:analizar --detalle               (atributos y carpetas)
 *
 * Al aplicar:
 *  - crea los DJs que estaban como categoría, en packs ("PACKS ALEX FUEGO"),
 *    como texto o solo en la carpeta del archivo, y los asigna a los tracks
 *    sin DJ (nunca cambia un DJ ya asignado);
 *  - corrige los géneros que no lo eran (DJs, "1latinos", packs, planes…) y
 *    junta los repetidos ("EDM" y "EDM");
 *  - marca como pack/video los tracks de esas categorías y desactiva los
 *    productos que eran planes;
 *  - quita códigos HTML de los textos (R&amp;B → R&B);
 *  - vuelve a enlazar con /music los archivos de dominios que ya no los
 *    sirven (busca el mismo nombre de archivo en el servidor);
 *  - arregla los tracks que tenían la "Muestra" como archivo de compra.
 * No toca títulos (salvo los códigos HTML), precios ni DJs ya asignados.
 */
class AnalizarWordPress extends Command
{
    protected $signature = 'wp:analizar
        {--aplicar : Aplica las correcciones en Laravel}
        {--es-dj=* : Categoría que SÍ es un DJ (por nombre); se recuerda al aplicar}
        {--no-es-dj=* : Categoría que NO es un DJ; se recuerda al aplicar}
        {--reenlazar=* : Dominio cuyos archivos se buscan en /music (se detecta solo)}
        {--sin-pruebas : No prueba la lectura de archivos ni busca en /music}
        {--detalle : Muestra también atributos y carpetas}';

    protected $description = 'Analiza el catálogo de WordPress y corrige DJs, géneros, tipos y archivos en Laravel';

    private WpCatalogo $wp;

    public function handle(): int
    {
        try {
            $this->wp = WpCatalogo::conectar();
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $aplicar = (bool) $this->option('aplicar');
        $this->wp->forzar((array) $this->option('es-dj'), (array) $this->option('no-es-dj'), $aplicar);

        $productos = $this->wp->productos();
        $relDj = $this->wp->relaciones('pa_dj');
        $conPaDj = $productos->filter(fn ($p) => isset($relDj[$p->ID]))->count();

        $this->titulo('1. WordPress');
        $this->line('Productos publicados: ' . number_format($productos->count())
            . ' · con el atributo "DJ": ' . number_format($conPaDj) . ' · sin él: ' . number_format($productos->count() - $conPaDj));

        $this->seccionCategorias();
        if ($this->option('detalle')) {
            $this->seccionDetalle();
        }
        [$caidos, $locales] = $this->seccionArchivos();
        $this->seccionSinDj($productos);

        return $this->seccionPlan($productos, $caidos, $locales) ? self::SUCCESS : self::FAILURE;
    }

    private function titulo(string $texto): void
    {
        $this->newLine();
        $this->line("<fg=green;options=bold>== {$texto} ==</>");
    }

    private function lista(iterable $items, int $max = 60): string
    {
        $items = collect($items);

        return $items->take($max)->join(', ') . ($items->count() > $max ? ' … y ' . ($items->count() - $max) . ' más' : '');
    }

    // ------------------------------------------------------------------

    private function seccionCategorias(): void
    {
        $categorias = $this->wp->terminos('product_cat');
        $clases = $this->wp->clasificacion();
        $n = [];
        foreach ($this->wp->relaciones('product_cat') as $cats) {
            foreach ($cats as $c) {
                $n[$c] = ($n[$c] ?? 0) + 1;
            }
        }
        $de = fn (string $clase) => collect($clases)->filter(fn ($c) => $c['clase'] === $clase)->sortByDesc(fn ($c, $id) => $n[$id] ?? 0);
        $nombre = fn ($id) => $categorias[$id]->name . ' (' . ($n[$id] ?? 0) . ')';

        $this->titulo('2. Categorías (' . $categorias->count() . ')');

        $djs = $de('dj');
        $this->line('<options=bold>DJs (' . $djs->count() . '):</>' . ($djs->isEmpty() ? ' ninguna categoría es un DJ' : ''));
        $djs->isEmpty() || $this->line('  ' . $this->lista($djs->map(function ($c, $id) use ($nombre, $categorias) {
            $txt = $nombre($id);
            $comun = ['se llama igual que un DJ del atributo "DJ"', 'es un DJ conocido'];
            if (! in_array($c['motivo'], $comun, true)) {
                $txt .= ' [' . $c['motivo'] . ']';
            }

            return $txt;
        }), 120));

        $packs = $de('pack');
        if ($packs->isNotEmpty()) {
            $this->line('<options=bold>Packs (' . $packs->count() . ') — sus tracks quedan como tipo "pack":</>');
            $this->line('  ' . $this->lista($packs->map(fn ($c, $id) => $nombre($id) . ($c['dj'] ? " → DJ {$c['dj']}" : ''))));
        }
        foreach (['contenedor' => 'Contenedores (no son género)', 'plan' => 'Planes (no son música: se desactivan)', 'grupo' => 'Agrupan DJs'] as $clase => $titulo) {
            $lista = $de($clase);
            if ($lista->isNotEmpty()) {
                $this->line("<options=bold>{$titulo}:</> " . $this->lista($lista->map(fn ($c, $id) => $nombre($id))));
            }
        }

        $generos = $de('genero');
        $revisar = $generos->filter(fn ($c) => $c['motivo'] !== 'género');
        $this->line('<options=bold>Géneros (' . $generos->count() . '):</> ' . $this->lista($generos->reject(fn ($c) => $c['motivo'] !== 'género')->map(fn ($c, $id) => $nombre($id)), 80));
        if ($revisar->isNotEmpty()) {
            $this->line('<options=bold>Quedan como género pero no parecen géneros (' . $revisar->count() . ') — ¿alguna es un DJ?</>');
            $this->line('  ' . $this->lista($revisar->map(fn ($c, $id) => $nombre($id) . (str_starts_with($c['motivo'], 'indicado') ? ' [a mano]' : '')), 80));
            $this->line('  Si alguna es un DJ: php artisan wp:analizar --es-dj="Nombre" (y luego con --aplicar)');
        }
        $f = $this->wp->forzados();
        if ($f['si'] || $f['no']) {
            $this->line('Indicado a mano — DJ: ' . (implode(', ', $f['si']) ?: '—') . ' · no DJ: ' . (implode(', ', $f['no']) ?: '—'));
        }
    }

    private function seccionDetalle(): void
    {
        $this->titulo('Detalle: atributos y carpetas');
        $nombres = [];
        foreach ($this->wp->archivos() as $d) {
            foreach ($d['atributos'] as $a) {
                $k = trim($a['name']) ?: '(sin nombre)';
                $nombres[$k] = ($nombres[$k] ?? 0) + 1;
            }
        }
        arsort($nombres);
        $this->line('Atributos: ' . $this->lista(collect($nombres)->map(fn ($v, $k) => "{$k} ({$v})"), 40));
        $carpetas = collect($this->wp->carpetas())->groupBy('canon')->map(fn ($g, $canon) => $g->first()['nombre'] . " ({$g->first()['total']})")->sortDesc();
        $this->line('Carpetas /dj/ (nombre sugerido): ' . $this->lista($carpetas->values(), 80));
    }

    /**
     * Dominios de los archivos de Laravel: cuáles leen bien y cuáles ya no
     * sirven los archivos (y si están en /music con el mismo nombre).
     *
     * @return array{0: array<string,bool>, 1: ?ArchivosLocales}
     */
    private function seccionArchivos(): array
    {
        $this->titulo('3. Archivos de los tracks (descargas y previews)');
        $hosts = [];
        foreach (Track::whereNotNull('file_url')->pluck('file_url') as $url) {
            $host = Str::lower((string) parse_url($url, PHP_URL_HOST)) ?: '(sin dominio)';
            $hosts[$host][] = $url;
        }
        uasort($hosts, fn ($a, $b) => count($b) <=> count($a));

        $caidos = [];
        foreach ((array) $this->option('reenlazar') as $h) {
            $caidos[Str::lower(trim($h))] = true;
        }
        foreach (array_slice($hosts, 0, 8, true) as $host => $urls) {
            $linea = sprintf('  · %s: %s archivos', $host, number_format(count($urls)));
            if (PreviewAuto::carpetaDeDominio($host) || $host === Str::lower((string) parse_url((string) config('musica.url'), PHP_URL_HOST))) {
                $this->line($linea . ' — en esta cuenta: OK (se lee del disco)');

                continue;
            }
            if ($this->option('sin-pruebas')) {
                $this->line($linea . (isset($caidos[$host]) ? ' — indicado para reenlazar' : ''));

                continue;
            }
            $muestras = collect($urls)->filter(fn ($u) => Str::endsWith(Str::lower($u), ['.mp3', '.wav']))->take(3);
            $resultados = $muestras->map(fn ($u) => PreviewAuto::probar($u));
            $ok = $resultados->contains(fn ($r) => str_starts_with($r, 'OK'));
            if (! $ok && $resultados->isNotEmpty()) {
                $caidos[$host] = true;
            }
            $this->line($linea . ($ok ? ' — OK' : ' — NO sirve los archivos: ' . Str::limit(preg_replace('/^NO:\s*/', '', (string) $resultados->first()), 170)));
        }

        $locales = null;
        if ($caidos && (! $this->option('sin-pruebas') || $this->option('reenlazar'))) {
            $locales = new ArchivosLocales();
            $this->line(sprintf('Buscando esos archivos en /music por nombre: %s archivos revisados en %.1f s.',
                number_format($locales->total), $locales->segundos));
            foreach (array_keys($caidos) as $host) {
                $urls = $hosts[$host] ?? [];
                $encontrados = collect($urls)->filter(fn ($u) => $locales->buscar($u));
                $faltan = collect($urls)->reject(fn ($u) => $locales->buscar($u));
                $this->line(sprintf('  · %s: %s de %s están en /music (se vuelven a enlazar al aplicar) · no se encontraron: %s',
                    $host, number_format($encontrados->count()), number_format(count($urls)), number_format($faltan->count())));
                if ($faltan->isNotEmpty()) {
                    $this->line('    Ejemplos que no están: ' . $this->lista($faltan->take(6)->map(fn ($u) => basename(rawurldecode((string) parse_url($u, PHP_URL_PATH)))), 6));
                }
            }
        } elseif (! $caidos && ! $this->option('sin-pruebas')) {
            $this->line('Todos los dominios probados sirven los archivos.');
        }

        return [$caidos, $locales];
    }

    private function seccionSinDj($productos): void
    {
        $indice = WpCatalogo::indiceDjs();
        $sin = $productos->reject(fn ($p) => $this->wp->esPlan($p->ID))->filter(function ($p) use (&$indice) {
            $origen = $this->wp->origenDj($p->ID);

            return $origen === null || ($origen[0] === 'carpeta' && $this->wp->djPara($origen, [], $indice) === null);
        });
        $this->titulo('4. Productos sin pista de DJ en WordPress (' . number_format($sin->count()) . ')');
        if ($sin->isEmpty()) {
            $this->line('Ninguno.');

            return;
        }
        $categorias = $this->wp->terminos('product_cat');
        $porCategoria = [];
        foreach ($sin as $p) {
            foreach ($this->wp->relaciones('product_cat')[$p->ID] ?? [0] as $c) {
                $clave = $categorias[$c]->name ?? '(sin categoría)';
                $porCategoria[$clave] = ($porCategoria[$clave] ?? 0) + 1;
            }
        }
        arsort($porCategoria);
        $this->line('Por categoría: ' . $this->lista(collect($porCategoria)->map(fn ($v, $k) => "{$k} ({$v})"), 25));
        foreach ($sin->take(5) as $p) {
            $archivo = $this->wp->archivos()[$p->ID]['archivo'] ?? '—';
            $this->line(sprintf('  · #%d %s — %s', $p->ID, Str::limit($p->post_title, 50), Str::limit((string) $archivo, 90)));
        }
    }

    // ------------------------------------------------------------------

    /** Plan de corrección (y aplicación con --aplicar). */
    private function seccionPlan($productos, array $caidos, ?ArchivosLocales $locales): bool
    {
        $aplicar = (bool) $this->option('aplicar');
        $this->titulo($aplicar ? '5. Aplicando las correcciones en Laravel' : '5. Plan de corrección (php artisan wp:analizar --aplicar)');

        $clases = $this->wp->clasificacion();
        $s = ['dj' => [], 'conflicto' => 0, 'sin_dj' => 0, 'genero' => 0, 'genero_quitado' => 0, 'tipo' => [], 'plan' => 0,
            'muestra' => 0, 'textos' => 0, 'reenlazados' => 0, 'previews_reenlazados' => 0, 'previews_rotos' => 0];
        $borrarArchivos = [];

        DB::beginTransaction();
        try {
            $indice = WpCatalogo::indiceDjs();
            $mapaPaDj = $this->wp->mapaPaDj($indice);
            [$mapaCats, $nuevosCats] = $this->wp->djsDeCategorias($indice, ! $aplicar);
            $antesDeNuevos = array_keys($indice);
            $generoPorTerm = $this->wp->mapaGeneros($aplicar);

            // Géneros falsos (DJs, contenedores, packs, planes…) y repetidos.
            $falsos = [];
            $repetidos = [];
            $porNombre = [];
            foreach (Genre::orderBy('id')->get() as $g) {
                $clase = $g->wp_term_id ? ($clases[$g->wp_term_id]['clase'] ?? 'genero') : 'genero';
                if ($clase !== 'genero') {
                    $falsos[$g->id] = $g->name;

                    continue;
                }
                $norm = WpCatalogo::normalizar($g->name);
                $principal = $generoPorTerm[$g->wp_term_id] ?? ($porNombre[$norm] ?? null);
                if ($principal && $principal !== $g->id) {
                    $repetidos[$g->id] = $principal;
                } else {
                    $porNombre[$norm] ??= $g->id;
                }
            }

            $tracks = Track::whereNotNull('wp_product_id')
                ->get(['id', 'wp_product_id', 'dj_id', 'genre_id', 'title', 'type', 'active', 'file_url', 'preview_url'])->keyBy('wp_product_id');
            $archivos = $this->wp->archivos();
            $conflictos = [];

            foreach ($productos as $p) {
                $track = $tracks[$p->ID] ?? null;
                if (! $track) {
                    continue;
                }
                $cambios = [];
                $esPlan = $this->wp->esPlan($p->ID);

                // DJ (solo a los que no tienen)
                $origen = $this->wp->origenDj($p->ID);
                $dj = $this->wp->djPara($origen, $mapaCats, $indice, $aplicar, $mapaPaDj);
                if ($dj !== null && ! $track->dj_id) {
                    $cambios['dj_id'] = $dj;
                    $s['dj'][$origen[0]] = ($s['dj'][$origen[0]] ?? 0) + 1;
                } elseif ($dj !== null && is_numeric($dj) && (int) $track->dj_id !== (int) $dj) {
                    $s['conflicto']++;
                    if (count($conflictos) < 8) {
                        $conflictos[] = "#{$track->id} {$track->title}: " . Dj::whereKey($track->dj_id)->value('name') . ' en Laravel, ' . Dj::whereKey($dj)->value('name') . ' según WordPress';
                    }
                } elseif ($dj === null && ! $track->dj_id && ! $esPlan) {
                    $s['sin_dj']++;
                }

                // Género: vacío, falso o repetido
                if (! $track->genre_id || isset($falsos[$track->genre_id]) || isset($repetidos[$track->genre_id])) {
                    $cat = $this->wp->categoriaGenero($p->ID);
                    $nuevo = $cat ? ($generoPorTerm[$cat] ?? null) : null;
                    if (! $nuevo && isset($repetidos[$track->genre_id])) {
                        $nuevo = $repetidos[$track->genre_id];
                    }
                    if ($nuevo !== $track->genre_id) {
                        $cambios['genre_id'] = $nuevo;
                        $nuevo ? $s['genero']++ : $s['genero_quitado']++;
                    }
                }

                // Tipo pack/video según las categorías
                $tipo = $this->wp->tipoDe($p->ID, $p->post_title);
                if ($track->type === 'audio' && in_array($tipo, ['pack', 'video', 'set'], true)) {
                    $cambios['type'] = $tipo;
                    $s['tipo'][$tipo] = ($s['tipo'][$tipo] ?? 0) + 1;
                }

                // Planes que se importaron como canciones
                if ($track->active && $esPlan) {
                    $cambios['active'] = false;
                    $s['plan']++;
                }

                // La "Muestra" estaba como archivo de compra
                $d = $archivos[$p->ID] ?? null;
                if ($d && $d['archivo'] && $d['preview'] && $track->file_url === $d['preview'] && $d['archivo'] !== $d['preview']) {
                    $cambios['file_url'] = $d['archivo'];
                    if (! $track->preview_url || PreviewAuto::esAutomatico($track->preview_url)) {
                        $cambios['preview_url'] = $d['preview'];
                        $borrarArchivos[] = $track->preview_url;
                    }
                    $s['muestra']++;
                }

                if ($aplicar && $cambios) {
                    Track::whereKey($track->id)->update($cambios);
                }
            }

            // Archivos de dominios que ya no los sirven → el mismo archivo en /music
            if ($caidos && $locales) {
                foreach (Track::get(['id', 'file_url', 'preview_url']) as $t) {
                    $cambios = [];
                    if (isset($caidos[Str::lower((string) parse_url((string) $t->file_url, PHP_URL_HOST))]) && ($nueva = $locales->buscar($t->file_url))) {
                        $cambios['file_url'] = $nueva;
                        $s['reenlazados']++;
                    }
                    if ($t->preview_url && isset($caidos[Str::lower((string) parse_url($t->preview_url, PHP_URL_HOST))])) {
                        $nueva = $locales->buscar($t->preview_url);
                        $cambios['preview_url'] = $nueva;   // sin copia local: se quita para generar uno nuevo
                        $nueva ? $s['previews_reenlazados']++ : $s['previews_rotos']++;
                    }
                    if ($cambios) {
                        $cambios += ['preview_auto_at' => null, 'preview_auto_info' => null];
                        if ($aplicar) {
                            Track::whereKey($t->id)->update($cambios);
                        }
                    }
                }
            }

            // Códigos HTML en textos (R&amp;B → R&B)
            $s['textos'] = $this->limpiarTextos($aplicar);

            // Géneros falsos que quedan vacíos y repetidos ya unidos
            $borrables = Genre::whereIn('id', array_merge(array_keys($falsos), array_keys($repetidos)))->withCount('tracks')->get()
                ->filter(fn ($g) => ! $aplicar || $g->tracks_count === 0 || isset($repetidos[$g->id]));
            if ($aplicar) {
                foreach ($repetidos as $de => $a) {
                    Track::where('genre_id', $de)->update(['genre_id' => $a]);
                }
                Genre::whereIn('id', $borrables->pluck('id'))->delete();
            }

            $aplicar ? DB::commit() : DB::rollBack();
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->error('No se aplicó nada: ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')');

            return false;
        }
        if ($aplicar) {
            foreach (array_filter($borrarArchivos) as $url) {
                PreviewAuto::borrarArchivo($url);
            }
        }

        // Resumen
        $nuevosOtros = collect($indice)->except($antesDeNuevos)->map(fn ($dj) => $dj->name)->unique()->values();
        $v = $aplicar ? ['Se crearon', 'recibieron', 'corregidos', 'Se borraron', 'cambiaron', 'Se desactivaron', 'quedaron', 'Se volvieron'] :
                        ['Se crearán', 'recibirán', 'a corregir', 'Se borrarán', 'cambiarán', 'Se desactivarán', 'quedarían', 'Se volverán'];
        $this->line("{$v[0]} " . count($nuevosCats) . ' DJ(s) desde categorías' . ($nuevosCats ? ': ' . $this->lista($nuevosCats, 40) : '.'));
        if ($nuevosOtros->isNotEmpty()) {
            $this->line("{$v[0]} " . $nuevosOtros->count() . ' DJ(s) desde texto o carpeta /dj/ (revisa los nombres en el admin): ' . $this->lista($nuevosOtros, 40));
        }
        $etq = ['pa_dj' => 'atributo DJ', 'categoria' => 'categoría', 'atributo' => 'texto "DJ"', 'carpeta' => 'carpeta /dj/'];
        $total = array_sum($s['dj']);
        $this->line("Tracks sin DJ que lo {$v[1]}: " . number_format($total)
            . ($total ? ' (' . collect($s['dj'])->map(fn ($n, $k) => ($etq[$k] ?? $k) . ": {$n}")->join(', ') . ')' : ''));
        $this->line("Géneros {$v[2]}: " . number_format($s['genero']) . ' tracks a su género real · ' . number_format($s['genero_quitado']) . ' sin género (solo tenían DJ/pack/contenedor)');
        $this->line("{$v[3]} " . $borrables->count() . ' género(s) falsos o repetidos' . ($borrables->isNotEmpty() ? ': ' . $this->lista($borrables->pluck('name'), 40) : '.'));
        if ($s['tipo']) {
            $this->line("Tracks que {$v[4]} de tipo: " . collect($s['tipo'])->map(fn ($n, $t) => "{$t}: {$n}")->join(', '));
        }
        if ($s['plan']) {
            $this->line("{$v[5]} {$s['plan']} producto(s) que eran planes, no canciones.");
        }
        if ($caidos) {
            $this->line("{$v[7]} a enlazar con /music: " . number_format($s['reenlazados']) . ' archivos de compra y ' . number_format($s['previews_reenlazados'])
                . ' previews' . ($s['previews_rotos'] ? ' · previews rotos quitados (se generarán nuevos): ' . number_format($s['previews_rotos']) : ''));
        }
        if ($s['muestra']) {
            $this->line("Tracks con la muestra como archivo de compra ({$v[2]}): {$s['muestra']}");
        }
        if ($s['textos']) {
            $this->line("Textos con códigos HTML ({$v[2]}): " . number_format($s['textos']));
        }
        $this->line("Tracks que {$v[6]} sin DJ: " . number_format($s['sin_dj']));
        if ($s['conflicto']) {
            $this->line("Tracks con otro DJ en Laravel (no se cambian): {$s['conflicto']}");
            foreach ($conflictos as $c) {
                $this->line('  · ' . $c);
            }
        }

        $this->newLine();
        $this->line('En Laravel: ' . number_format(Track::count()) . ' tracks (' . number_format(Track::where('active', true)->count()) . ' activos)'
            . ' · activos sin DJ: ' . number_format(Track::where('active', true)->whereNull('dj_id')->count())
            . ' · sin preview: ' . number_format(Track::where(fn ($q) => $q->whereNull('preview_url')->orWhere('preview_url', ''))->count())
            . ' · DJs: ' . number_format(Dj::count()) . ' · géneros: ' . number_format(Genre::count()));
        $this->info($aplicar
            ? 'Listo. Luego genera los previews en Admin → Música ("Reintentar los que fallaron" y "Generar previews faltantes").'
            : 'No se cambió nada. Si el plan está bien: php artisan wp:analizar --aplicar');

        return true;
    }

    /** Quita códigos HTML (&amp;, &#8211;…) de títulos, artistas, BPM, DJs y géneros. Devuelve cuántos. */
    private function limpiarTextos(bool $aplicar): int
    {
        $n = 0;
        $patron = '/&(#[0-9]+|#x[0-9a-f]+|[a-z]+);/i';
        foreach ([[Track::class, ['title', 'artist', 'bpm']], [Dj::class, ['name']], [Genre::class, ['name']]] as [$modelo, $campos]) {
            $q = $modelo::query()->where(function ($w) use ($campos) {
                foreach ($campos as $campo) {
                    $w->orWhere($campo, 'like', '%&%;%');
                }
            });
            foreach ($q->get(array_merge(['id'], $campos)) as $fila) {
                $cambios = [];
                foreach ($campos as $campo) {
                    if ($fila->$campo !== null && preg_match($patron, $fila->$campo)) {
                        $cambios[$campo] = WpCatalogo::texto($fila->$campo);
                    }
                }
                if ($cambios) {
                    $n++;
                    if ($aplicar) {
                        $modelo::whereKey($fila->id)->update($cambios);
                    }
                }
            }
        }

        return $n;
    }
}
