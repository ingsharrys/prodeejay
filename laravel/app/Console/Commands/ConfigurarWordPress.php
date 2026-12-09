<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use PDO;
use Throwable;

/**
 * Copia los datos de conexión de WordPress (wp-config.php) a las variables
 * WP_DB_* del .env, sin que haya que escribir ni mostrar la contraseña.
 */
class ConfigurarWordPress extends Command
{
    protected $signature = 'wp:configurar {wpconfig? : Ruta a wp-config.php (si no, se busca en las carpetas superiores)}';

    protected $description = 'Configura WP_DB_* en el .env leyendo el wp-config.php de WordPress';

    public function handle(): int
    {
        $ruta = $this->argument('wpconfig') ?: $this->buscarWpConfig();
        if (! $ruta || ! is_file($ruta)) {
            $this->error('No encontré wp-config.php. Indica la ruta: php artisan wp:configurar /ruta/a/wp-config.php');

            return self::FAILURE;
        }

        $datos = $this->leerWpConfig((string) file_get_contents($ruta));
        foreach (['DB_NAME', 'DB_USER', 'DB_PASSWORD', 'DB_HOST'] as $clave) {
            if (! isset($datos[$clave])) {
                $this->error("No pude leer {$clave} en {$ruta}");

                return self::FAILURE;
            }
        }

        [$host, $puerto] = array_pad(explode(':', $datos['DB_HOST'], 2), 2, '3306');
        // "localhost" hace que PHP use el socket; 127.0.0.1 es lo que funciona en Hostinger.
        if ($host === 'localhost') {
            $host = '127.0.0.1';
        }

        $valores = [
            'WP_DB_HOST' => $host,
            'WP_DB_PORT' => $puerto ?: '3306',
            'WP_DB_DATABASE' => $datos['DB_NAME'],
            'WP_DB_USERNAME' => $datos['DB_USER'],
            'WP_DB_PASSWORD' => $datos['DB_PASSWORD'],
            'WP_DB_PREFIX' => $datos['table_prefix'] ?? 'wp_',
        ];

        try {
            $pdo = new PDO(
                "mysql:host={$valores['WP_DB_HOST']};port={$valores['WP_DB_PORT']};dbname={$valores['WP_DB_DATABASE']};charset=utf8mb4",
                $valores['WP_DB_USERNAME'],
                $valores['WP_DB_PASSWORD'],
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]
            );
            $total = $pdo->query('SELECT COUNT(*) FROM `'.str_replace('`', '', $valores['WP_DB_PREFIX']).'posts`')->fetchColumn();
        } catch (Throwable $e) {
            $this->error('Los datos de wp-config.php no conectan: '.$e->getMessage());
            $this->line('No se cambió el .env.');

            return self::FAILURE;
        }

        $this->guardarEnv($valores);

        $this->info("Conexión con WordPress correcta ({$total} entradas en {$valores['WP_DB_PREFIX']}posts).");
        $this->line("Base: {$valores['WP_DB_DATABASE']} · usuario: {$valores['WP_DB_USERNAME']} · servidor: {$valores['WP_DB_HOST']}:{$valores['WP_DB_PORT']}");

        if (is_file($this->laravel->getCachedConfigPath())) {
            $this->call('config:cache');
        }
        $this->line('Ya puedes ejecutar: php artisan wp:import');

        return self::SUCCESS;
    }

    private function buscarWpConfig(): ?string
    {
        $dir = base_path();
        for ($i = 0; $i < 6; $i++) {
            $dir = dirname($dir);
            if (is_file($dir.'/wp-config.php')) {
                return $dir.'/wp-config.php';
            }
        }

        return null;
    }

    /** @return array<string,string> */
    private function leerWpConfig(string $php): array
    {
        $datos = [];
        $cadena = '(?:\'((?:[^\'\\\\]|\\\\.)*)\'|"((?:[^"\\\\]|\\\\.)*)")';

        // Sin comentarios, para no leer un define() desactivado.
        $php = (string) preg_replace('~/\*.*?\*/|^[ \t]*(?://|#)[^\n]*~ms', '', $php);

        preg_match_all('/define\s*\(\s*[\'"](DB_NAME|DB_USER|DB_PASSWORD|DB_HOST)[\'"]\s*,\s*'.$cadena.'\s*\)/', $php, $m, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
        foreach ($m as $d) {
            $datos[$d[1]] = $this->valor($d[2], $d[3] ?? null);
        }

        if (preg_match('/\$table_prefix\s*=\s*'.$cadena.'\s*;/', $php, $p, PREG_UNMATCHED_AS_NULL)) {
            $datos['table_prefix'] = $this->valor($p[1], $p[2] ?? null);
        }

        return $datos;
    }

    /** Valor de una cadena PHP: entre comillas simples o dobles. */
    private function valor(?string $simples, ?string $dobles): string
    {
        return $simples !== null
            ? strtr($simples, ['\\\\' => '\\', "\\'" => "'"])
            : stripcslashes((string) $dobles);
    }

    /** @param array<string,string> $valores */
    private function guardarEnv(array $valores): void
    {
        $archivo = base_path('.env');
        $lineas = is_file($archivo) ? file($archivo, FILE_IGNORE_NEW_LINES) : [];
        $lineas = array_values(array_filter($lineas, fn ($l) => ! preg_match('/^\s*(WP_DB_(HOST|PORT|DATABASE|USERNAME|PASSWORD|PREFIX))\s*=/', $l)));
        while ($lineas && trim(end($lineas)) === '') {
            array_pop($lineas);
        }

        $lineas[] = '';
        $lineas[] = '# Base de WordPress (escrito por php artisan wp:configurar)';
        foreach ($valores as $clave => $valor) {
            $lineas[] = $clave.'='.$this->comillas($valor);
        }

        file_put_contents($archivo, implode("\n", $lineas)."\n");
    }

    private function comillas(string $valor): string
    {
        return str_contains($valor, "'")
            ? '"'.addcslashes($valor, '\\"$').'"'
            : "'".$valor."'";
    }
}
