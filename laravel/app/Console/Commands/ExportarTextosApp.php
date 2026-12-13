<?php

namespace App\Console\Commands;

use App\Support\Textos;
use Illuminate\Console\Command;

/**
 * Copia los textos originales de la app (lang/{idioma}/movil.php) a los JSON
 * que trae la app (src/i18n/es.json y en.json) para cuando no hay conexión.
 * Lo editado en el administrador lo descarga la app desde /api/textos.
 */
class ExportarTextosApp extends Command
{
    protected $signature = 'textos:exportar-app {ruta : Carpeta src/i18n de la app}';

    protected $description = 'Genera los JSON de textos que trae la app móvil';

    public function handle(): int
    {
        $ruta = rtrim((string) $this->argument('ruta'), '/');
        if (! is_dir($ruta)) {
            $this->error("No existe la carpeta {$ruta}");

            return self::FAILURE;
        }
        foreach (array_keys(Textos::IDIOMAS) as $idioma) {
            $textos = Textos::originales($idioma, 'movil');
            file_put_contents("{$ruta}/{$idioma}.json", json_encode($textos, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
            $this->info("{$ruta}/{$idioma}.json: ".count($textos).' textos');
        }

        return self::SUCCESS;
    }
}
