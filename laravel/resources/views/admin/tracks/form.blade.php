@extends('layouts.admin')

@section('title', $track->exists ? 'Editar track' : 'Subir track')
@section('titulo_pagina', $track->exists ? 'Editar track' : 'Subir track')

@section('content')
<div class="form" style="max-width:720px;margin:0;">
    <form method="POST" action="{{ $track->exists ? route('admin.tracks.update', $track) : route('admin.tracks.store') }}" enctype="multipart/form-data">
        @csrf
        @if ($track->exists) @method('PUT') @endif

        <label>Título *</label>
        <input type="text" name="title" value="{{ old('title', $track->title) }}" required>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;">
            <div>
                <label>Tipo *</label>
                <select name="type" class="sel" style="width:100%;border-radius:8px;">
                    @foreach (['audio' => 'Audio', 'video' => 'Video', 'pack' => 'Pack', 'set' => 'Set'] as $v => $l)
                        <option value="{{ $v }}" @selected(old('type', $track->type) === $v)>{{ $l }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label>Precio (USD) *</label>
                <input type="number" step="0.01" min="0" name="price" value="{{ old('price', $track->price) }}" required>
            </div>
            <div>
                <label>DJ</label>
                <select name="dj_id" class="sel" style="width:100%;border-radius:8px;">
                    <option value="">— Sin DJ —</option>
                    @foreach ($djs as $dj)
                        <option value="{{ $dj->id }}" @selected(old('dj_id', $track->dj_id) == $dj->id)>{{ $dj->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label>Género</label>
                <select name="genre_id" class="sel" style="width:100%;border-radius:8px;">
                    <option value="">— Sin género —</option>
                    @foreach ($genres as $genre)
                        <option value="{{ $genre->id }}" @selected(old('genre_id', $track->genre_id) == $genre->id)>{{ $genre->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label>Artista original</label>
                <input type="text" name="artist" value="{{ old('artist', $track->artist) }}">
            </div>
            <div>
                <label>BPM</label>
                <input type="text" name="bpm" value="{{ old('bpm', $track->bpm) }}">
            </div>
        </div>

        <label style="margin-top:22px;"><i class="fas fa-file-audio" style="color:#1db954;"></i> Archivo completo (lo que se descarga al comprar)</label>
        <div class="mx-campo">
            <input type="url" name="file_url" id="file_url" data-titulo="Archivo completo — elige la carpeta" value="{{ old('file_url', $track->file_url) }}" placeholder="https://prodeejayremix.com/music/...">
            <button type="button" class="mx-abrir" data-explorador="file_url"><i class="fas fa-folder-open"></i> Elegir o subir en carpetas</button>
        </div>
        <p data-elegido-para="file_url" style="display:none;color:#1db954;font-size:12px;margin:6px 0 0;"></p>
        <p style="color:#777;font-size:12px;margin:6px 0 0;">Navega por las carpetas de /music, crea las que necesites y sube el archivo ahí (MP3, WAV, ZIP, MP4…, sin límite de tamaño).</p>

        <label style="margin-top:22px;"><i class="fas fa-headphones" style="color:#1db954;"></i> Preview (lo que se escucha gratis)</label>
        <div class="mx-campo">
            <input type="url" name="preview_url" id="preview_url" data-titulo="Preview — elige la carpeta" value="{{ old('preview_url', $track->preview_url) }}" placeholder="https://.../preview.mp3">
            <button type="button" class="mx-abrir" data-explorador="preview_url"><i class="fas fa-folder-open"></i> Elegir o subir en carpetas</button>
        </div>
        <p data-elegido-para="preview_url" style="display:none;color:#1db954;font-size:12px;margin:6px 0 0;"></p>
        @if ($track->exists)
            <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin:10px 0 4px;">
                <button type="button" class="mx-abrir" id="pvUno" style="margin:0;"><i class="fas fa-wand-magic-sparkles"></i> {{ \App\Support\PreviewAuto::esAutomatico($track->preview_url) ? 'Regenerar preview automático' : 'Generar preview automático' }}</button>
                <span id="pvUnoMsg" style="font-size:12px;color:#9a9a9a;">Toma {{ config('musica.preview.segundos', 60) }} s del archivo completo (MP3) o {{ config('musica.preview.segundos_wav', 30) }} s (WAV).</span>
            </div>
            <audio id="pvUnoAudio" controls preload="none" style="width:100%;max-width:520px;margin:6px 0;{{ $track->preview_url ? '' : 'display:none;' }}" @if ($track->preview_url) src="{{ $track->preview_url }}" @endif></audio>
            @if ($track->preview_auto_info && ! $track->preview_url)
                <p style="color:#ff9b9b;font-size:12px;margin:4px 0 0;">Último intento automático: {{ $track->preview_auto_info }}</p>
            @endif
        @else
            <p style="color:#777;font-size:12px;margin:6px 0 0;">Si lo dejas vacío, al guardar se genera un preview automático a partir del archivo completo (MP3/WAV).</p>
        @endif
        <label style="color:#777;font-size:12px;">…o subir un preview corto directamente (MP3, máx. 50 MB)</label>
        <input type="file" name="preview_file" accept=".mp3,.wav,.ogg,.m4a" style="padding:8px;">

        <label>Fecha de lanzamiento</label>
        <input type="date" name="released_at" value="{{ old('released_at', $track->released_at?->format('Y-m-d')) }}">

        <label style="display:flex;align-items:center;gap:8px;">
            <input type="checkbox" name="active" value="1" style="width:auto;" @checked(old('active', $track->active)) >
            Visible en la tienda
        </label>

        <button class="btn" type="submit">{{ $track->exists ? 'Guardar cambios' : 'Crear track' }}</button>
    </form>
</div>

@include('admin.tracks._explorador')
@if ($track->exists)
<script>
(function () {
    const btn = document.getElementById('pvUno');
    if (!btn) return;
    const msg = document.getElementById('pvUnoMsg'), audio = document.getElementById('pvUnoAudio'), campo = document.getElementById('preview_url');
    btn.addEventListener('click', async function () {
        if (campo.value.trim() !== @json((string) $track->preview_url)) {
            msg.style.color = '#e8b433';
            msg.textContent = 'Guarda primero los cambios del preview o del archivo completo.';
            return;
        }
        btn.disabled = true;
        msg.style.color = '#9a9a9a';
        msg.textContent = 'Generando… (puede tardar unos segundos si el archivo está en otro servidor)';
        try {
            const r = await fetch(@json(route('admin.tracks.preview', $track)), {
                method: 'POST',
                headers: {'X-CSRF-TOKEN': @json(csrf_token()), 'Accept': 'application/json'},
            });
            const j = await r.json();
            if (j.estado === 'ok') {
                campo.value = j.url;
                audio.src = j.url; audio.style.display = '';
                msg.style.color = '#1db954';
                msg.textContent = '✔ ' + j.mensaje.charAt(0).toUpperCase() + j.mensaje.slice(1) + '. Ya quedó guardado.';
            } else {
                msg.style.color = '#ff9b9b';
                msg.textContent = '✘ ' + (j.mensaje || 'No se pudo generar.');
            }
        } catch (e) {
            msg.style.color = '#ff9b9b';
            msg.textContent = '✘ Error de conexión: ' + e.message;
        }
        btn.disabled = false;
    });
})();
</script>
@endif
@endsection
