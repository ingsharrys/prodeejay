<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cambia una URL base por otra en todos los datos que guardan enlaces
 * (canciones, fotos de DJs, páginas, menú y ajustes como el logo).
 * Se usa al mudar el sitio de servidor o de dominio.
 */
class ReemplazarUrls extends Command
{
    protected $signature = 'urls:reemplazar
        {anterior : URL base vieja, ej. http://200.7.108.43/~prodeejayremix/nueva}
        {nueva : URL base nueva, ej. https://nuevo.prodeejayremix.com}
        {--aplicar : Hace los cambios. Sin esta opción solo muestra qué cambiaría}';

    protected $description = 'Reemplaza una URL base por otra en canciones, DJs, páginas, menú y ajustes';

    /** Tabla => columnas que pueden contener enlaces. */
    private const COLUMNAS = [
        'tracks'     => ['preview_url', 'file_url'],
        'djs'        => ['image_url'],
        'pages'      => ['content_es', 'content_en', 'blocks', 'og_image'],
        'menu_items' => ['url'],
        'settings'   => ['value'],
    ];

    public function handle(): int
    {
        $anterior = rtrim((string) $this->argument('anterior'), '/');
        $nueva = rtrim((string) $this->argument('nueva'), '/');
        if ($anterior === '' || $nueva === '' || $anterior === $nueva) {
            $this->error('Indica dos URLs distintas.');

            return self::FAILURE;
        }
        $aplicar = (bool) $this->option('aplicar');

        // Las columnas JSON (bloques de páginas) guardan "/" como "\/".
        $variantes = [[$anterior, $nueva], [str_replace('/', '\/', $anterior), str_replace('/', '\/', $nueva)]];

        $filas = [];
        $total = 0;
        foreach (self::COLUMNAS as $tabla => $columnas) {
            if (! Schema::hasTable($tabla)) {
                continue;
            }
            foreach ($columnas as $columna) {
                if (! Schema::hasColumn($tabla, $columna)) {
                    continue;
                }
                $afectadas = 0;
                foreach ($variantes as [$de, $a]) {
                    $consulta = DB::table($tabla)->where($columna, 'like', '%' . addcslashes($de, '%_\\') . '%');
                    $cuantas = (clone $consulta)->count();
                    if ($cuantas && $aplicar) {
                        $consulta->update([$columna => DB::raw('REPLACE(' . $columna . ', ' . DB::getPdo()->quote($de) . ', ' . DB::getPdo()->quote($a) . ')')]);
                    }
                    $afectadas += $cuantas;
                }
                if ($afectadas) {
                    $filas[] = [$tabla, $columna, $afectadas];
                    $total += $afectadas;
                }
            }
        }

        if (! $total) {
            $this->info("No se encontró ningún enlace con {$anterior}");

            return self::SUCCESS;
        }

        $this->table(['Tabla', 'Columna', 'Registros'], $filas);
        if ($aplicar) {
            $this->info("Listo: {$total} registro(s) ahora apuntan a {$nueva}");
        } else {
            $this->warn("Simulación: no se cambió nada. Para aplicar, repite el comando con --aplicar");
        }

        return self::SUCCESS;
    }
}
