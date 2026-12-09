<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Musica;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Explorador de la carpeta /music para el formulario de tracks: navegar,
 * crear carpetas y subir archivos grandes por trozos.
 */
class MusicaArchivosController extends Controller
{
    public function listar(Request $request): JsonResponse
    {
        try {
            $carpeta = Musica::resolver((string) $request->query('carpeta', ''));
        } catch (RuntimeException $e) {
            return $this->error($e->getMessage(), 400);
        }
        $relativa = Musica::relativa($carpeta);
        $nivel = $relativa === '' ? 0 : count(explode('/', $relativa));

        return response()->json(Musica::listar($carpeta) + [
            'carpeta' => $relativa,
            'puede_crear' => $nivel < Musica::profundidad(),
        ]);
    }

    public function crearCarpeta(Request $request): JsonResponse
    {
        try {
            $padre = Musica::resolver((string) $request->input('carpeta', ''));
        } catch (RuntimeException $e) {
            return $this->error($e->getMessage(), 400);
        }

        $nombre = Musica::nombreCarpeta((string) $request->input('nombre', ''));
        if (! $nombre) {
            return $this->error('Escribe un nombre válido (letras, números, espacios y guiones; máximo 60).', 422);
        }
        $relativaPadre = Musica::relativa($padre);
        $nivel = $relativaPadre === '' ? 1 : count(explode('/', $relativaPadre)) + 1;
        if ($nivel > Musica::profundidad()) {
            return $this->error('Máximo '.Musica::profundidad().' niveles de carpetas dentro de /music.', 422);
        }

        $nueva = $padre.'/'.$nombre;
        if (file_exists($nueva)) {
            return $this->error('Esa carpeta ya existe.', 409);
        }
        if (! @mkdir($nueva, 0755)) {
            return $this->error('No se pudo crear la carpeta (revisa los permisos de /music).', 500);
        }

        return response()->json(['carpeta' => Musica::relativa($nueva)]);
    }

    /**
     * Recibe un trozo. Llegan en orden; con el primero se verifica el tipo
     * real del archivo y con el último se mueve a la carpeta elegida.
     */
    public function subir(Request $request): JsonResponse
    {
        $id = (string) $request->input('id');
        $indice = (int) $request->input('indice', -1);
        $total = (int) $request->input('total', 0);
        $tamano = (int) $request->input('tamano', 0);
        $maximo = (int) config('musica.maximo');

        if (! preg_match('/^[a-f0-9]{32}$/', $id) || $indice < 0 || $total < 1 || $indice >= $total
            || $tamano < 1 || $tamano > $maximo || $total > (int) ceil($maximo / (256 * 1024))) {
            return $this->error('Datos de subida no válidos.', 400);
        }

        try {
            $nombre = Musica::nombreArchivo((string) $request->input('nombre'));
            $carpeta = Musica::resolver((string) $request->input('carpeta', ''));
        } catch (RuntimeException $e) {
            return $this->error($e->getMessage(), 422);
        }

        $trozo = $request->file('trozo');
        if (! $trozo || ! $trozo->isValid()) {
            return $this->error('No llegó el trozo del archivo. Intenta de nuevo.', 400);
        }
        if ($trozo->getSize() < 1 || $trozo->getSize() > 8 * 1024 * 1024) {
            return $this->error('Trozo de tamaño no válido.', 400);
        }

        $tmp = $this->carpetaTemporal();
        $prefijo = $tmp.'/'.$request->user()->id.'-'.$id;
        $parte = $prefijo.'.part';
        $estadoRuta = $prefijo.'.json';
        $esperado = ['nombre' => $nombre, 'carpeta' => Musica::relativa($carpeta), 'tamano' => $tamano, 'total' => $total];

        if ($indice === 0) {
            $this->limpiarTemporales($tmp);
            @unlink($parte);
            $estado = $esperado + ['recibidos' => 0];
        } else {
            $estado = is_readable($estadoRuta) ? json_decode((string) file_get_contents($estadoRuta), true) : null;
            if (! is_array($estado) || array_intersect_key($estado, $esperado) != $esperado || $indice !== (int) $estado['recibidos']) {
                return $this->error('La subida se interrumpió. Vuelve a subir el archivo.', 409);
            }
        }

        $destino = fopen($parte, 'ab');
        $origen = fopen($trozo->getRealPath(), 'rb');
        stream_copy_to_stream($origen, $destino);
        fclose($origen);
        fclose($destino);
        clearstatcache(true, $parte);

        $ext = strtolower(pathinfo($nombre, PATHINFO_EXTENSION));
        if ($indice === 0 && ! Musica::contenidoValido($parte, $ext)) {
            @unlink($parte);

            return $this->error("El contenido no corresponde a un archivo .{$ext} válido.", 415);
        }
        if (filesize($parte) > $tamano) {
            @unlink($parte);
            @unlink($estadoRuta);

            return $this->error('El archivo es más grande de lo indicado.', 400);
        }

        $estado['recibidos'] = $indice + 1;
        if ($estado['recibidos'] < $total) {
            file_put_contents($estadoRuta, json_encode($estado));

            return response()->json(['recibidos' => $estado['recibidos']]);
        }

        // Último trozo.
        @unlink($estadoRuta);
        if (filesize($parte) !== $tamano) {
            @unlink($parte);

            return $this->error('El archivo llegó incompleto. Intenta de nuevo.', 400);
        }

        $final = $request->boolean('reemplazar') ? $nombre : Musica::nombreLibre($carpeta, $nombre);
        $rutaFinal = $carpeta.'/'.$final;
        if (! @rename($parte, $rutaFinal)) {
            if (! @copy($parte, $rutaFinal)) {
                @unlink($parte);

                return $this->error('No se pudo guardar el archivo en la carpeta (revisa los permisos).', 500);
            }
            @unlink($parte);
        }
        @chmod($rutaFinal, 0644);

        $relativa = Musica::relativa($rutaFinal);

        return response()->json([
            'nombre' => $final,
            'ruta' => $relativa,
            'url' => Musica::url($relativa),
        ]);
    }

    /** Trozos en curso: storage/app/musica-tmp (fuera de la carpeta pública). */
    private function carpetaTemporal(): string
    {
        $dir = storage_path('app/musica-tmp');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        return $dir;
    }

    /** Borra trozos abandonados de hace más de un día. */
    private function limpiarTemporales(string $tmp): void
    {
        foreach (glob($tmp.'/*.{part,json}', GLOB_BRACE) ?: [] as $archivo) {
            if (filemtime($archivo) < time() - 86400) {
                @unlink($archivo);
            }
        }
    }

    private function error(string $mensaje, int $codigo): JsonResponse
    {
        return response()->json(['mensaje' => $mensaje], $codigo);
    }
}
