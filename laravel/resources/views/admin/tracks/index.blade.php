@extends('layouts.admin')

@section('title', 'Música')
@section('titulo_pagina', 'Música')

@section('content')
<style>
.pv-panel{background:#181818;border:1px solid #242424;border-radius:12px;padding:16px 18px;margin-bottom:18px}
.pv-panel h2{font-size:15px;margin:0 0 10px;color:#fff}
.pv-panel h2 i{color:#1db954;margin-right:6px}
.pv-stats{display:grid;grid-template-columns:repeat(5,1fr);gap:10px;margin-bottom:12px}
@media(max-width:900px){.pv-stats{grid-template-columns:repeat(2,1fr)}}
.pv-stats div{background:#202020;border-radius:10px;padding:10px 12px;color:#9a9a9a;font-size:12px;line-height:1.35}
.pv-stats strong{display:block;color:#fff;font-size:20px}
.pv-acciones{display:flex;gap:10px;flex-wrap:wrap;align-items:center}
.pv-barra{height:8px;background:#242424;border-radius:99px;overflow:hidden;margin:12px 0 6px;display:none}
.pv-barra i{display:block;height:100%;width:0;background:#1db954;transition:width .3s}
.pv-log{max-height:240px;overflow:auto;font-size:12px;line-height:1.6;display:none;background:#121212;border-radius:8px;padding:8px 10px}
.pv-log .ok{color:#7ee2a8}.pv-log .omitido{color:#b3b3b3}.pv-log .error{color:#ff9b9b}
.pv-log a{color:inherit}
.pv-ayuda{color:#8a8a8a;font-size:12px;margin:10px 0 0;line-height:1.5}
.pv-ayuda code{background:#242424;color:#1db954;padding:1px 6px;border-radius:4px}
.pv-ico{font-size:13px}
</style>

<div class="pv-panel">
    <h2><i class="fas fa-headphones"></i> Previews (lo que se escucha gratis)</h2>
    <div class="pv-stats">
        <div><strong id="pvCon">{{ number_format($previews['total'] - $previews['sin']) }}</strong>con preview (<span id="pvAuto">{{ number_format($previews['auto']) }}</span> automáticos)</div>
        <div><strong id="pvSin">{{ number_format($previews['sin']) }}</strong>sin preview</div>
        <div><strong id="pvPend">{{ number_format($previews['pendientes']) }}</strong>se pueden generar ahora</div>
        <div><strong id="pvErr">{{ number_format($previews['errores']) }}</strong>dieron error</div>
        <div><strong id="pvOmi">{{ number_format($previews['omitidos']) }}</strong>sin MP3/WAV (ZIP, video o sin archivo)</div>
    </div>
    <div class="pv-acciones">
        <button type="button" class="btn" id="pvGenerar" @disabled($previews['pendientes'] === 0)><i class="fas fa-wand-magic-sparkles"></i> Generar previews faltantes</button>
        <button type="button" class="btn-sec btn-sm" id="pvParar" style="display:none;"><i class="fas fa-stop"></i> Detener</button>
        <a class="btn-sec btn-sm" href="{{ route('admin.tracks', ['preview' => 'sin']) }}"><i class="fas fa-filter"></i> Ver solo los que no tienen preview</a>
        @if ($previews['errores'] > 0)
            <form method="POST" action="{{ route('admin.tracks.previews.reintentar') }}" style="display:inline;margin:0;">
                @csrf
                <button class="btn-sec btn-sm" type="submit"><i class="fas fa-rotate"></i> Reintentar los que fallaron</button>
            </form>
        @endif
    </div>
    <div class="pv-barra" id="pvBarra"><i></i></div>
    <div class="pv-log" id="pvLog"></div>
    <p class="pv-ayuda">
        Se toma un fragmento de <strong>{{ config('musica.preview.segundos', 60) }} s</strong> desde el {{ round(config('musica.preview.inicio', 0.35) * 100) }} % de la canción (MP3)
        o de {{ config('musica.preview.segundos_wav', 30) }} s (WAV), sin descargar el archivo completo, y se guarda en <code>/music/{{ config('musica.preview.carpeta', 'previews-auto') }}</code>.
        Los ZIP y los videos necesitan un preview subido a mano. Al guardar un track sin preview también se genera solo.
        Para todo el catálogo de una vez también puedes usar la terminal: <code>php artisan previews:generar</code>
    </p>
</div>

<form class="controles" method="get" style="padding-top:0;">
    <input class="inp" type="text" name="q" value="{{ request('q') }}" placeholder="Buscar track...">
    @if ($sinPreview)<input type="hidden" name="preview" value="sin">@endif
    <button class="btn" type="submit">Buscar</button>
    @if ($sinPreview)<a class="btn-sec btn-sm" href="{{ route('admin.tracks') }}">Quitar filtro "sin preview"</a>@endif
    <a class="btn" href="{{ route('admin.tracks.create') }}"><i class="fas fa-plus"></i> Subir track</a>
</form>

<table class="tabla" style="margin-top:18px;">
    <thead>
        <tr><th>Título</th><th>DJ</th><th>Tipo</th><th>Preview</th><th class="num">Precio</th><th>Fecha</th><th></th></tr>
    </thead>
    <tbody>
        @forelse ($tracks as $track)
            <tr>
                <td>{{ Str::limit($track->title, 60) }} @unless($track->active) <span style="color:#a33;">(inactivo)</span> @endunless</td>
                <td>{{ $track->dj?->name ?? '—' }}</td>
                <td>{{ $track->type }}</td>
                <td class="pv-ico" id="pv-{{ $track->id }}">
                    @if (trim((string) $track->preview_url) !== '')
                        <span style="color:#1db954;" title="{{ $track->preview_url }}"><i class="fas fa-headphones"></i> {{ \App\Support\PreviewAuto::esAutomatico($track->preview_url) ? 'Automático' : 'Sí' }}</span>
                    @elseif ($track->preview_auto_info && str_starts_with($track->preview_auto_info, 'error'))
                        <span style="color:#ff9b9b;" title="{{ $track->preview_auto_info }}"><i class="fas fa-circle-xmark"></i> Error</span>
                    @elseif ($track->preview_auto_info && str_starts_with($track->preview_auto_info, 'omitido'))
                        <span style="color:#b3b3b3;" title="{{ $track->preview_auto_info }}"><i class="fas fa-minus"></i> No aplica</span>
                    @else
                        <span style="color:#e8b433;"><i class="fas fa-triangle-exclamation"></i> Falta</span>
                    @endif
                </td>
                <td class="num">${{ number_format((float) $track->price, 2) }}</td>
                <td>{{ $track->released_at?->format('d-m-Y') }}</td>
                <td style="text-align:right;white-space:nowrap;">
                    <a class="btn-sec btn-sm" href="{{ route('admin.tracks.edit', $track) }}">Editar</a>
                    <form method="POST" action="{{ route('admin.tracks.destroy', $track) }}" style="display:inline"
                          onsubmit="return confirm('¿Eliminar este track?');">
                        @csrf @method('DELETE')
                        <button class="btn-sec btn-sm" type="submit" style="border-color:#a33;color:#ffb4b4;">Eliminar</button>
                    </form>
                </td>
            </tr>
        @empty
            <tr><td colspan="7">{{ $sinPreview ? '¡Todos los tracks tienen preview!' : 'No hay tracks todavía.' }}</td></tr>
        @endforelse
    </tbody>
</table>
<div class="pagin">{{ $tracks->onEachSide(1)->links('partials.pagination') }}</div>

<script>
(function () {
    const btn = document.getElementById('pvGenerar'), parar = document.getElementById('pvParar');
    const barra = document.getElementById('pvBarra'), log = document.getElementById('pvLog');
    if (!btn) return;
    let corriendo = false, inicial = {{ (int) $previews['pendientes'] }}, hechos = 0, fallos = 0;
    const fmt = n => Number(n).toLocaleString('es');
    const marca = {ok: '✔', omitido: '–', error: '✘'};

    function linea(r) {
        const d = document.createElement('div');
        d.className = r.estado;
        const a = document.createElement('a');
        a.href = r.editar; a.textContent = '#' + r.id + ' ' + r.titulo;
        d.append(marca[r.estado] + ' ', a, ': ' + r.mensaje);
        log.prepend(d);
        const celda = document.getElementById('pv-' + r.id);
        if (celda) celda.innerHTML = r.estado === 'ok'
            ? '<span style="color:#1db954;"><i class="fas fa-headphones"></i> Automático</span>'
            : (r.estado === 'error' ? '<span style="color:#ff9b9b;"><i class="fas fa-circle-xmark"></i> Error</span>' : '<span style="color:#b3b3b3;"><i class="fas fa-minus"></i> No aplica</span>');
    }

    async function lote() {
        try {
            const r = await fetch(@json(route('admin.tracks.previews.lote')), {
                method: 'POST',
                headers: {'X-CSRF-TOKEN': @json(csrf_token()), 'Accept': 'application/json', 'Content-Type': 'application/json'},
                body: JSON.stringify({cantidad: 3}),
            });
            if (!r.ok) throw new Error('HTTP ' + r.status);
            const j = await r.json();
            fallos = 0;
            j.resultados.forEach(linea);
            hechos += j.resultados.length;
            document.getElementById('pvCon').textContent = fmt(j.total - j.sin);
            document.getElementById('pvSin').textContent = fmt(j.sin);
            document.getElementById('pvPend').textContent = fmt(j.pendientes);
            document.getElementById('pvErr').textContent = fmt(j.errores);
            document.getElementById('pvOmi').textContent = fmt(j.omitidos);
            document.getElementById('pvAuto').textContent = fmt(j.auto);
            barra.firstElementChild.style.width = (inicial ? Math.min(100, hechos / inicial * 100) : 100) + '%';
            if (corriendo && j.pendientes > 0 && j.resultados.length) {
                setTimeout(lote, 200);
            } else {
                terminar(j.pendientes > 0 ? 'Pausado. Quedan ' + fmt(j.pendientes) + '.' : '¡Listo! Ya no quedan previews por generar.');
            }
        } catch (e) {
            // Una tanda cortada (servidor del archivo lento) no detiene todo: el
            // track que tardó ya quedó marcado con error y se sigue con el resto.
            fallos++;
            if (corriendo && fallos <= 3) {
                const d = document.createElement('div'); d.className = 'error';
                d.textContent = '⟳ Una tanda se cortó (' + e.message + '); continuando…';
                log.prepend(d);
                setTimeout(lote, 3000);
            } else {
                terminar('Se interrumpió (' + e.message + '). Pulsa de nuevo para continuar donde quedó.');
            }
        }
    }

    function terminar(texto) {
        corriendo = false;
        btn.disabled = false; parar.style.display = 'none';
        btn.innerHTML = '<i class="fas fa-wand-magic-sparkles"></i> Generar previews faltantes';
        const d = document.createElement('div'); d.style.fontWeight = '700'; d.textContent = texto; log.prepend(d);
    }

    btn.addEventListener('click', function () {
        corriendo = true; hechos = 0; fallos = 0;
        inicial = parseInt(document.getElementById('pvPend').textContent.replace(/\D/g, ''), 10) || inicial;
        btn.disabled = true; parar.style.display = '';
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Generando…';
        barra.style.display = 'block'; log.style.display = 'block';
        lote();
    });
    parar.addEventListener('click', function () { corriendo = false; parar.style.display = 'none'; });
})();
</script>
@endsection
