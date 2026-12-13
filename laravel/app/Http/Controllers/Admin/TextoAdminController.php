<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Texto;
use App\Support\Textos;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Administración → Idiomas y textos: editar en español e inglés los textos
 * del sitio web y de la app. Solo se guarda lo que cambia respecto al original.
 */
class TextoAdminController extends Controller
{
    private const POR_PAGINA = 40;

    public function index(Request $request)
    {
        $ambito = $request->query('ambito') === 'app' ? 'app' : 'web';
        $grupo = array_search($ambito, Textos::GRUPOS, true);
        $q = mb_strtolower(trim((string) $request->query('q', '')));
        $soloCambiados = $request->boolean('cambiados');

        $originales = [];
        $cambios = [];
        foreach (array_keys(Textos::IDIOMAS) as $idioma) {
            $originales[$idioma] = Textos::originales($idioma, $grupo);
            $cambios[$idioma] = Texto::where('grupo', $grupo)->where('idioma', $idioma)->pluck('valor', 'clave')->all();
        }

        $filas = [];
        foreach (array_keys($originales['es'] + $originales['en']) as $clave) {
            $fila = ['clave' => $clave, 'modificado' => false];
            foreach (array_keys(Textos::IDIOMAS) as $idioma) {
                $original = (string) ($originales[$idioma][$clave] ?? '');
                $fila[$idioma] = ['original' => $original, 'valor' => $cambios[$idioma][$clave] ?? $original, 'cambiado' => isset($cambios[$idioma][$clave])];
                $fila['modificado'] = $fila['modificado'] || isset($cambios[$idioma][$clave]);
            }
            if ($soloCambiados && ! $fila['modificado']) {
                continue;
            }
            if ($q !== '' && ! str_contains(mb_strtolower($clave.' '.$fila['es']['valor'].' '.$fila['en']['valor']), $q)) {
                continue;
            }
            $filas[] = $fila;
        }

        $pagina = max(1, (int) $request->query('page', 1));
        $paginador = new LengthAwarePaginator(
            array_slice($filas, ($pagina - 1) * self::POR_PAGINA, self::POR_PAGINA),
            count($filas), self::POR_PAGINA, $pagina,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return view('admin.textos.index', [
            'ambito' => $ambito,
            'grupo' => $grupo,
            'filas' => $paginador,
            'q' => $request->query('q', ''),
            'soloCambiados' => $soloCambiados,
            'totalCambios' => Texto::where('grupo', $grupo)->count(),
        ]);
    }

    public function update(Request $request)
    {
        $request->validate([
            'grupo' => ['required', 'in:'.implode(',', array_keys(Textos::GRUPOS))],
            'textos' => ['array'],
            'textos.*' => ['array'],
            'textos.*.*' => ['nullable', 'string', 'max:2000'],
        ]);
        $grupo = $request->input('grupo');
        $guardados = 0;

        foreach (array_keys(Textos::IDIOMAS) as $idioma) {
            $originales = Textos::originales($idioma, $grupo);
            foreach ((array) $request->input("textos.{$idioma}", []) as $clave => $valor) {
                // Solo claves que existen en el original (nada inventado desde el formulario).
                if (! array_key_exists($clave, Textos::originales('es', $grupo) + $originales)) {
                    continue;
                }
                $valor = trim((string) $valor);
                $condicion = ['grupo' => $grupo, 'clave' => $clave, 'idioma' => $idioma];
                // Vacío o igual al original = usar el original.
                if ($valor === '' || $valor === (string) ($originales[$clave] ?? '')) {
                    $guardados += Texto::where($condicion)->delete();
                } else {
                    Texto::updateOrCreate($condicion, ['valor' => $valor]);
                    $guardados++;
                }
            }
        }
        Textos::olvidar($grupo);

        return back()->with('status', $guardados ? "Textos guardados ({$guardados} cambio(s)). Ya se ven en el ".(Textos::GRUPOS[$grupo] === 'app' ? 'app (al abrirla de nuevo)' : 'sitio web').'.' : 'No había cambios.');
    }

    public function restaurar(Request $request)
    {
        $request->validate([
            'grupo' => ['required', 'in:'.implode(',', array_keys(Textos::GRUPOS))],
            'clave' => ['required', 'string', 'max:150'],
        ]);
        Texto::where('grupo', $request->input('grupo'))->where('clave', $request->input('clave'))->delete();
        Textos::olvidar($request->input('grupo'));

        return back()->with('status', 'Se restauró el texto original de "'.$request->input('clave').'".');
    }
}
