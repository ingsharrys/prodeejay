<?php

namespace App\Console\Commands;

use App\Models\Dj;
use App\Models\Genre;
use App\Models\Track;
use App\Support\PreviewAuto;
use App\Support\WpCatalogo;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Analiza el catálogo de WordPress (sin datos de clientes) y lo compara con
 * Laravel: dónde está el DJ de cada producto, qué categorías son DJs y no
 * géneros, dónde están los archivos y si este servidor puede leerlos.
 *
 *   php artisan wp:analizar            (solo muestra el informe y el plan)
 *   php artisan wp:analizar --aplicar  (corrige DJs y géneros en Laravel)
 *
 * Al aplicar: crea los DJs que estaban como categoría, asigna el DJ a los
 * tracks que no tienen, cambia los géneros que en realidad eran DJs y
 * borra esos géneros si quedan vacíos. No toca títulos, precios, archivos
 * ni previews, ni cambia un DJ ya asignado.
 */
class AnalizarWordPress extends Command
{
    protected $signature = 'wp:analizar
        {--aplicar : Aplica la corrección de DJs y géneros en Laravel}
        {--sin-pruebas : No prueba la descarga de archivos desde este servidor}';

    protected $description = 'Analiza el catálogo de WordPress y corrige DJs y géneros de los tracks';

    private WpCatalogo $wp;

    public function handle(): int
    {
        try {
            $this->wp = WpCatalogo::conectar();
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $productos = $this->wp->productos();
        $categorias = $this->wp->terminos('product_cat');
        $terminosDj = $this->wp->terminos('pa_dj');
        $relCats = $this->wp->relaciones('product_cat');
        $relDj = $this->wp->relaciones('pa_dj');
        $archivos = $this->wp->archivos();
        $djCats = $this->wp->categoriasDj();

        $this->titulo('1. Resumen de WordPress');
        $this->line('Productos publicados: ' . number_format($productos->count()));
        foreach ($this->taxonomiasDeProductos() as $tax => $n) {
            $this->line("  · {$tax}: " . number_format($n) . ' términos');
        }
        $conPaDj = collect($productos)->filter(fn ($p) => isset($relDj[$p->ID]))->count();
        $this->line('Productos con el atributo "DJ" (pa_dj): ' . number_format($conPaDj) . ' · sin él: ' . number_format($productos->count() - $conPaDj));

        $this->seccionCategorias($categorias, $djCats, $relCats);
        $this->seccionAtributos($archivos);
        $this->seccionArchivos($archivos);
        if (! $this->option('sin-pruebas')) {
            $this->seccionPruebas($archivos);
        }
        $this->seccionMuestras($productos, $categorias, $djCats, $relCats, $archivos);

        return $this->seccionPlan($productos, $djCats) ? self::SUCCESS : self::FAILURE;
    }

    // ------------------------------------------------------------------

    private function titulo(string $texto): void
    {
        $this->newLine();
        $this->line("<fg=green;options=bold>== {$texto} ==</>");
    }

    private function taxonomiasDeProductos(): array
    {
        return DB::connection('wordpress')->table($this->wp->prefix . 'term_relationships as tr')
            ->join($this->wp->prefix . 'term_taxonomy as tt', 'tr.term_taxonomy_id', '=', 'tt.term_taxonomy_id')
            ->join($this->wp->prefix . 'posts as p', 'p.ID', '=', 'tr.object_id')
            ->where('p.post_type', 'product')
            ->groupBy('tt.taxonomy')
            ->orderByRaw('COUNT(DISTINCT tt.term_id) DESC')
            ->pluck(DB::raw('COUNT(DISTINCT tt.term_id) as n'), 'tt.taxonomy')
            ->all();
    }

    private function seccionCategorias($categorias, array $djCats, array $relCats): void
    {
        $productosPor = [];
        foreach ($relCats as $cats) {
            foreach ($cats as $c) {
                $productosPor[$c] = ($productosPor[$c] ?? 0) + 1;
            }
        }
        $nombre = fn ($id) => $categorias[$id]->name ?? "#{$id}";
        $padre = fn ($c) => (int) $c->parent > 0 ? ' ← ' . $nombre((int) $c->parent) : '';

        $this->titulo('2. Categorías de producto (' . $categorias->count() . ')');

        $this->line('<options=bold>Se detectaron como DJ (' . count($djCats) . '):</>');
        $i = 0;
        foreach (collect($djCats)->sortByDesc(fn ($m, $id) => $productosPor[$id] ?? 0) as $id => $motivo) {
            if (++$i > 80) {
                $this->line('  … y ' . (count($djCats) - 80) . ' más');
                break;
            }
            $c = $categorias[$id];
            $this->line(sprintf('  · %s (%s productos)%s — %s', $c->name, number_format($productosPor[$id] ?? 0), $padre($c), $motivo));
        }

        $grupos = $categorias->filter(fn ($c, $id) => $this->wp->esGrupoDjs($id));
        $resto = $categorias->filter(fn ($c, $id) => ! isset($djCats[$id]) && ! isset($grupos[$id]) && ! in_array($c->slug, WpCatalogo::CONTENEDORES, true));
        $generos = $resto->filter(fn ($c) => WpCatalogo::pareceGenero($c->name));
        $dudosas = $resto->reject(fn ($c) => WpCatalogo::pareceGenero($c->name));

        $this->line('<options=bold>Géneros (' . $generos->count() . '):</> ' . $generos
            ->sortByDesc(fn ($c, $id) => $productosPor[$id] ?? 0)->take(60)
            ->map(fn ($c, $id) => $c->name . ' (' . ($productosPor[$id] ?? 0) . ')')->join(', '));

        $this->line('<options=bold>Otras categorías, se tratan como género (' . $dudosas->count() . ') — revisa si alguna es un DJ:</>');
        $this->line('  ' . $dudosas->sortByDesc(fn ($c, $id) => $productosPor[$id] ?? 0)->take(80)
            ->map(fn ($c, $id) => $c->name . ' (' . ($productosPor[$id] ?? 0) . ')' . ((int) $c->parent > 0 ? ' ← ' . $nombre((int) $c->parent) : ''))->join(', '));

        if ($grupos->isNotEmpty()) {
            $this->line('Agrupan DJs (no son género): ' . $grupos->map(fn ($c) => $c->name)->join(', '));
        }
        $contenedores = $categorias->filter(fn ($c) => in_array($c->slug, WpCatalogo::CONTENEDORES, true));
        if ($contenedores->isNotEmpty()) {
            $this->line('Contenedores (no son género): ' . $contenedores->map(fn ($c, $id) => $c->name . ' (' . ($productosPor[$id] ?? 0) . ')')->join(', '));
        }
    }

    private function seccionAtributos(array $archivos): void
    {
        $this->titulo('3. Atributos personalizados de los productos');
        $nombres = [];
        foreach ($archivos as $d) {
            foreach ($d['atributos'] as $a) {
                $clave = trim($a['name']) ?: '(sin nombre)';
                $nombres[$clave] = ($nombres[$clave] ?? 0) + 1;
            }
        }
        arsort($nombres);
        $this->line('  ' . collect($nombres)->take(40)->map(fn ($n, $k) => "{$k} ({$n})")->join(', '));

        $conPreview = collect($archivos)->filter(fn ($d) => $d['preview'])->count();
        $conArchivo = collect($archivos)->filter(fn ($d) => $d['archivo'])->count();
        $conDjAttr = collect($archivos)->filter(fn ($d) => $d['dj'])->count();
        $this->line("Con archivo completo: {$conArchivo} · con preview: {$conPreview} · con atributo \"DJ\" de texto: {$conDjAttr}");

        $claves = DB::connection('wordpress')->table($this->wp->prefix . 'postmeta as pm')
            ->join($this->wp->prefix . 'posts as p', 'p.ID', '=', 'pm.post_id')
            ->where('p.post_type', 'product')
            ->where(fn ($q) => $q->where('pm.meta_key', 'like', '%audio%')->orWhere('pm.meta_key', 'like', '%mp3%')
                ->orWhere('pm.meta_key', 'like', '%preview%')->orWhere('pm.meta_key', 'like', '%demo%')
                ->orWhere('pm.meta_key', 'like', '%sample%')->orWhere('pm.meta_key', 'like', '%dj%')
                ->orWhere('pm.meta_key', 'like', '%video%')->orWhere('pm.meta_key', 'like', '%file%')
                ->orWhere('pm.meta_key', 'like', '%url%'))
            ->groupBy('pm.meta_key')->orderByRaw('COUNT(*) DESC')->limit(30)
            ->pluck(DB::raw('COUNT(*) as n'), 'pm.meta_key');
        $this->line('Campos de audio/archivos en postmeta: ' . ($claves->isEmpty() ? 'ninguno' : $claves->map(fn ($n, $k) => "{$k} ({$n})")->join(', ')));
    }

    private function seccionArchivos(array $archivos): void
    {
        $this->titulo('4. Dónde están los archivos completos');
        $hosts = [];
        $carpetas = [];
        foreach ($archivos as $d) {
            if (! $d['archivo']) {
                continue;
            }
            $host = Str::lower((string) parse_url($d['archivo'], PHP_URL_HOST)) ?: '(sin dominio)';
            $ext = Str::lower(pathinfo((string) parse_url($d['archivo'], PHP_URL_PATH), PATHINFO_EXTENSION)) ?: 'sin extensión';
            $hosts[$host]['total'] = ($hosts[$host]['total'] ?? 0) + 1;
            $hosts[$host]['ext'][$ext] = ($hosts[$host]['ext'][$ext] ?? 0) + 1;
            if ($c = WpCatalogo::carpetaDj($d['archivo'])) {
                $carpetas[$c] = ($carpetas[$c] ?? 0) + 1;
            }
        }
        uasort($hosts, fn ($a, $b) => $b['total'] <=> $a['total']);
        foreach (array_slice($hosts, 0, 10, true) as $host => $h) {
            arsort($h['ext']);
            $local = PreviewAuto::carpetaDeDominio($host);
            $this->line(sprintf('  · %s: %s archivos (%s)%s', $host, number_format($h['total']),
                collect($h['ext'])->take(6)->map(fn ($n, $e) => "{$e} {$n}")->join(', '),
                $local ? ' — está en esta misma cuenta: se lee directo del disco' : ''));
        }
        arsort($carpetas);
        $this->line('Carpetas /dj/ más usadas: ' . (empty($carpetas) ? 'ninguna'
            : collect($carpetas)->take(40)->map(fn ($n, $c) => "{$c} ({$n})")->join(', ')));
    }

    private function seccionPruebas(array $archivos): void
    {
        $this->titulo('5. ¿Este servidor puede leer los archivos? (para los previews)');
        $porHost = [];
        foreach ($archivos as $d) {
            $url = $d['archivo'];
            if (! $url || ! in_array(Str::lower(pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION)), ['mp3', 'wav'], true)) {
                continue;
            }
            $host = Str::lower((string) parse_url($url, PHP_URL_HOST));
            if (count($porHost[$host] ?? []) < 2) {
                $porHost[$host][] = $url;
            }
        }
        foreach (array_slice($porHost, 0, 4, true) as $host => $urls) {
            foreach ($urls as $url) {
                $this->line('  · ' . Str::limit($url, 95) . "\n      → " . PreviewAuto::probar($url));
            }
        }
        if (empty($porHost)) {
            $this->line('  No hay archivos MP3/WAV que probar.');
        }
    }

    private function seccionMuestras($productos, $categorias, array $djCats, array $relCats, array $archivos): void
    {
        $this->titulo('6. Ejemplos de productos sin DJ en el atributo "DJ"');
        $relDj = $this->wp->relaciones('pa_dj');
        $sin = collect($productos)->reject(fn ($p) => isset($relDj[$p->ID]))->take(8);
        foreach ($sin as $p) {
            $origen = $this->wp->origenDj($p->ID);
            $cats = collect($relCats[$p->ID] ?? [])->map(fn ($id) => ($categorias[$id]->name ?? "#{$id}") . (isset($djCats[$id]) ? '[DJ]' : ''))->join(', ');
            $attrs = collect($archivos[$p->ID]['atributos'] ?? [])->map(fn ($a) => $a['name'])->join(', ');
            $this->line(sprintf("  · #%d %s\n      categorías: %s\n      atributos: %s\n      archivo: %s\n      → DJ: %s",
                $p->ID, Str::limit($p->post_title, 70), $cats ?: '—', $attrs ?: '—',
                Str::limit((string) ($archivos[$p->ID]['archivo'] ?? '—'), 90),
                $origen ? "{$origen[0]}: " . ($origen[0] === 'categoria' ? ($categorias[$origen[1]]->name ?? $origen[1]) : $origen[1]) : 'no se encontró'));
        }
    }

    /** Plan de corrección (y aplicación con --aplicar). */
    private function seccionPlan($productos, array $djCats): bool
    {
        $aplicar = (bool) $this->option('aplicar');
        $this->titulo($aplicar ? '7. Aplicando la corrección en Laravel' : '7. Plan de corrección (php artisan wp:analizar --aplicar)');

        $indice = WpCatalogo::indiceDjs();
        $indiceAntes = $indice;
        $mapaPaDj = $this->wp->mapaPaDj($indice);
        [$mapaCats, $nuevos] = $this->wp->djsDeCategorias($indice, ! $aplicar);
        $generoPorTerm = Genre::whereNotNull('wp_term_id')->pluck('id', 'wp_term_id')->all();
        $grupos = $this->wp->terminos('product_cat')->keys()->filter(fn ($id) => $this->wp->esGrupoDjs($id))->all();
        $generosDj = Genre::whereIn('wp_term_id', array_merge(array_keys($djCats), $grupos))->pluck('id')->all();

        $tracks = Track::whereNotNull('wp_product_id')->get(['id', 'wp_product_id', 'dj_id', 'genre_id', 'title', 'file_url', 'preview_url'])->keyBy('wp_product_id');
        $archivos = $this->wp->archivos();
        $stats = ['dj' => [], 'genero' => 0, 'genero_quitado' => 0, 'conflicto' => 0, 'sin_dj' => 0, 'muestra' => 0];
        $djsTexto = [];
        $antesDjs = Dj::count();
        $conflictos = [];

        DB::beginTransaction();
        try {
            foreach ($productos as $p) {
                $track = $tracks[$p->ID] ?? null;
                if (! $track) {
                    continue;
                }
                $origen = $this->wp->origenDj($p->ID);
                $dj = WpCatalogo::djPara($origen, $mapaCats, $indice, $aplicar, $mapaPaDj);
                $cambios = [];

                if ($origen && $origen[0] === 'atributo' && $dj !== null && ! isset($indiceAntes[WpCatalogo::normalizar($origen[1])])) {
                    $djsTexto[WpCatalogo::normalizar($origen[1])] = $origen[1];
                }
                if ($dj !== null && ! $track->dj_id) {
                    $cambios['dj_id'] = $dj;
                    $stats['dj'][$origen[0]] = ($stats['dj'][$origen[0]] ?? 0) + 1;
                } elseif ($dj !== null && is_numeric($dj) && (int) $track->dj_id !== (int) $dj) {
                    $stats['conflicto']++;
                    if (count($conflictos) < 10) {
                        $conflictos[] = "#{$track->id} {$track->title}: en Laravel " . Dj::whereKey($track->dj_id)->value('name') . ', en WordPress ' . Dj::whereKey($dj)->value('name');
                    }
                } elseif ($dj === null && ! $track->dj_id) {
                    $stats['sin_dj']++;
                }

                // Género: se corrige si está vacío o si en realidad era un DJ.
                if (! $track->genre_id || in_array($track->genre_id, $generosDj, true)) {
                    $cat = $this->wp->categoriaGenero($p->ID);
                    $nuevo = $cat ? ($generoPorTerm[$cat] ?? null) : null;
                    if ($nuevo !== $track->genre_id) {
                        $cambios['genre_id'] = $nuevo;
                        $nuevo ? $stats['genero']++ : $stats['genero_quitado']++;
                    }
                }

                // La importación anterior tomaba una "Muestra"/"Escuchar"… como el
                // archivo de compra: se pone el archivo completo y la muestra como preview.
                $d = $archivos[$p->ID] ?? null;
                if ($d && $d['archivo'] && $d['preview'] && $track->file_url === $d['preview'] && $d['archivo'] !== $d['preview']) {
                    $cambios['file_url'] = $d['archivo'];
                    if (! $track->preview_url || PreviewAuto::esAutomatico($track->preview_url)) {
                        $cambios['preview_url'] = $d['preview'];
                        if ($aplicar) {
                            PreviewAuto::borrarArchivo($track->preview_url);
                        }
                    }
                    $stats['muestra']++;
                }

                if ($aplicar && $cambios) {
                    Track::whereKey($track->id)->update($cambios);
                }
            }

            // Géneros que eran DJs y quedaron sin tracks.
            $vacios = Genre::whereIn('id', $generosDj)->withCount('tracks')->get()->filter(fn ($g) => $aplicar ? $g->tracks_count === 0 : true);
            if ($aplicar) {
                Genre::whereIn('id', $vacios->pluck('id'))->delete();
            }
            $aplicar ? DB::commit() : DB::rollBack();
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->error('No se aplicó nada: ' . $e->getMessage());

            return false;
        }

        $verbo = $aplicar ? 'Se crearon' : 'Se crearán';
        $this->line("{$verbo} " . count($nuevos) . ' DJ(s) que estaban como categoría' . ($nuevos ? ': ' . Str::limit(implode(', ', $nuevos), 600) : '.'));
        if ($djsTexto) {
            $this->line("{$verbo} " . count($djsTexto) . ' DJ(s) que venían como texto en el atributo "DJ": ' . Str::limit(implode(', ', $djsTexto), 400));
        }
        $etiquetas = ['pa_dj' => 'atributo DJ', 'categoria' => 'categoría', 'atributo' => 'atributo de texto "DJ"', 'carpeta' => 'carpeta /dj/ del archivo'];
        $total = array_sum($stats['dj']);
        $this->line(($aplicar ? 'Tracks que recibieron DJ: ' : 'Tracks sin DJ que lo recibirán: ') . number_format($total)
            . ($total ? ' (' . collect($stats['dj'])->map(fn ($n, $k) => ($etiquetas[$k] ?? $k) . ": {$n}")->join(', ') . ')' : ''));
        $this->line(($aplicar ? 'Tracks con género corregido: ' : 'Tracks cuyo género se corregirá: ') . number_format($stats['genero'])
            . ' · quedan sin género (solo tenían la categoría del DJ): ' . number_format($stats['genero_quitado']));
        $this->line(($aplicar ? 'Géneros borrados' : 'Géneros que se borrarán') . ' por ser DJs: ' . ($vacios->isEmpty() ? 'ninguno' : Str::limit($vacios->pluck('name')->join(', '), 600)));
        $this->line('Tracks que seguirán sin DJ (no hay pista en WordPress): ' . number_format($stats['sin_dj']));
        $this->line(($aplicar ? 'Tracks con el archivo de compra corregido' : 'Tracks cuyo archivo de compra se corregirá')
            . ' (tenían la muestra en vez del archivo completo): ' . number_format($stats['muestra']));
        if ($stats['conflicto']) {
            $this->line("Tracks con otro DJ en Laravel (no se cambian): {$stats['conflicto']}");
            foreach ($conflictos as $c) {
                $this->line('  · ' . $c);
            }
        }

        $this->newLine();
        $this->line('En Laravel: ' . number_format(Track::count()) . ' tracks · sin DJ: ' . number_format(Track::whereNull('dj_id')->count())
            . ' · sin preview: ' . number_format(Track::where(fn ($q) => $q->whereNull('preview_url')->orWhere('preview_url', ''))->count())
            . ' · DJs: ' . number_format(Dj::count()) . ' · géneros: ' . number_format(Genre::count()));
        if (! $aplicar) {
            $this->info('No se cambió nada. Si el plan está bien, ejecuta: php artisan wp:analizar --aplicar');
        } else {
            $this->info('Listo. Revisa Música y DJs en el administrador.');
        }

        return true;
    }
}
