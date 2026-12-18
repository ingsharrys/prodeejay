<?php

namespace App\Console\Commands;

use App\Models\Track;
use App\Support\PreviewAuto;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * Genera los previews que faltan a partir del archivo completo (MP3/WAV).
 *
 *   php artisan previews:generar              (los que nunca se intentaron)
 *   php artisan previews:generar --reintentar (también los que dieron error)
 *   php artisan previews:generar --id=120 --id=121
 *   php artisan previews:generar --limite=50
 */
class GenerarPreviews extends Command
{
    protected $signature = 'previews:generar
        {--reintentar : Vuelve a intentar los que dieron error}
        {--id=* : Solo estos tracks (también regenera los automáticos)}
        {--limite=0 : Máximo de tracks a procesar (0 = todos)}';

    protected $description = 'Genera previews de 60 s (MP3) o 30 s (WAV) para los tracks que no tienen';

    public function handle(): int
    {
        $ids = array_filter(array_map('intval', (array) $this->option('id')));

        $consulta = Track::query()->orderBy('id');
        if ($ids) {
            $consulta->whereIn('id', $ids);
        } else {
            $consulta->where(fn (Builder $w) => $w->whereNull('preview_url')->orWhere('preview_url', ''))
                ->whereNotNull('file_url')->where('file_url', '!=', '')
                ->where(function (Builder $w) {
                    $w->whereNull('preview_auto_at');
                    if ($this->option('reintentar')) {
                        $w->orWhere('preview_auto_info', 'like', 'error:%');
                    }
                });
        }
        if ((int) $this->option('limite') > 0) {
            $consulta->take((int) $this->option('limite'));
        }

        $tracks = $consulta->get();
        if ($tracks->isEmpty()) {
            $this->info('No hay tracks pendientes de preview.');

            return self::SUCCESS;
        }

        $this->info("Generando previews de {$tracks->count()} track(s)…");
        $conteo = ['ok' => 0, 'omitido' => 0, 'error' => 0];

        foreach ($tracks as $track) {
            if ($ids && trim((string) $track->preview_url) !== '' && ! PreviewAuto::esAutomatico($track->preview_url)) {
                $this->line("  · #{$track->id} {$track->title}: tiene preview propio, no se toca");

                continue;
            }
            $r = PreviewAuto::generar($track);
            $conteo[$r['estado']]++;
            $marca = ['ok' => '<info>✔</info>', 'omitido' => '<comment>–</comment>', 'error' => '<error>✘</error>'][$r['estado']];
            $this->line("  {$marca} #{$track->id} {$track->title}: {$r['mensaje']}");
        }

        $this->newLine();
        $this->info("Listo: {$conteo['ok']} generados, {$conteo['omitido']} omitidos (no son MP3/WAV), {$conteo['error']} con error.");
        if ($conteo['error'] > 0) {
            $this->line('Los que dieron error se pueden reintentar con: php artisan previews:generar --reintentar');
        }

        return self::SUCCESS;
    }
}
