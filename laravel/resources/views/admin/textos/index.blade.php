@extends('layouts.admin')

@section('title', 'Idiomas y textos')
@section('titulo_pagina', 'Idiomas y textos')

@section('content')
<style>
    .tx-tabs { display:flex; gap:8px; margin:0 0 14px; }
    .tx-tabs a { padding:9px 16px; border-radius:99px; background:#242424; color:#b3b3b3; text-decoration:none; font-size:13px; font-weight:600; }
    .tx-tabs a.on { background:#1db954; color:#000; }
    .tx-filtros { display:flex; flex-wrap:wrap; gap:10px; align-items:center; margin:0 0 14px; }
    .tx-filtros input[type=search] { background:#242424; border:1px solid #333; color:#fff; border-radius:8px; padding:9px 12px; font-size:13px; min-width:260px; outline:none; }
    .tx-filtros input[type=search]:focus { border-color:#1db954; }
    .tx-tabla { width:100%; border-collapse:separate; border-spacing:0 8px; }
    .tx-tabla th { text-align:left; color:#8a8a8a; font-size:12px; font-weight:600; padding:0 8px; }
    .tx-tabla td { background:#181818; vertical-align:top; padding:10px 8px; }
    .tx-tabla td:first-child { border-radius:10px 0 0 10px; width:200px; }
    .tx-tabla td:last-child { border-radius:0 10px 10px 0; }
    .tx-clave { font-family:ui-monospace,Menlo,monospace; font-size:11.5px; color:#b3b3b3; word-break:break-all; }
    .tx-mod { display:inline-block; margin-top:6px; font-size:10.5px; font-weight:700; color:#1ed760; background:rgba(29,185,84,.14); padding:2px 7px; border-radius:99px; }
    .tx-tabla textarea { width:100%; min-height:42px; resize:vertical; background:#242424; border:1px solid #333; color:#fff; border-radius:8px; padding:8px 10px; font-size:13px; font-family:inherit; line-height:1.4; outline:none; }
    .tx-tabla textarea:focus { border-color:#1db954; }
    .tx-tabla textarea.cambiado { border-color:#1db95466; }
    .tx-orig { color:#777; font-size:11px; margin-top:4px; }
    .tx-guardar { position:sticky; bottom:0; background:linear-gradient(transparent, #121212 35%); padding:18px 0 8px; display:flex; gap:12px; align-items:center; }
    .tx-restaurar { background:none; border:0; color:#ff6b7a; font-size:11px; cursor:pointer; padding:0; margin-top:6px; }
    .tx-pag { display:flex; gap:6px; flex-wrap:wrap; margin:10px 0; }
    .tx-pag a, .tx-pag span { padding:6px 11px; border-radius:6px; background:#242424; color:#b3b3b3; font-size:12px; text-decoration:none; }
    .tx-pag span.on { background:#1db954; color:#000; }
</style>

<p style="color:#b3b3b3;font-size:13px;max-width:820px;margin:0 0 16px;">
    Edita los textos en español e inglés. Lo que cambies reemplaza al texto original; si dejas un campo vacío
    (o igual al original) se vuelve a usar el original. Las palabras entre llaves como <code>{n}</code>,
    <code>{titulo}</code> o <code>{fecha}</code> se reemplazan solas: déjalas tal cual.
</p>

<div class="tx-tabs">
    <a href="{{ route('admin.textos', ['ambito' => 'web']) }}" class="{{ $ambito === 'web' ? 'on' : '' }}"><i class="fas fa-globe"></i> Sitio web</a>
    <a href="{{ route('admin.textos', ['ambito' => 'app']) }}" class="{{ $ambito === 'app' ? 'on' : '' }}"><i class="fas fa-mobile-screen"></i> App móvil</a>
</div>

<form method="GET" action="{{ route('admin.textos') }}" class="tx-filtros">
    <input type="hidden" name="ambito" value="{{ $ambito }}">
    <input type="search" name="q" value="{{ $q }}" placeholder="Buscar texto o clave…">
    <label style="display:flex;align-items:center;gap:6px;font-size:13px;color:#b3b3b3;">
        <input type="checkbox" name="cambiados" value="1" @checked($soloCambiados) onchange="this.form.submit()" style="width:auto;"> Solo los modificados ({{ $totalCambios }})
    </label>
    <button class="btn" type="submit" style="width:auto;margin:0;padding:9px 16px;">Buscar</button>
</form>

@if ($filas->total() === 0)
    <p style="color:#777;">No hay textos que coincidan.</p>
@else
    <form method="POST" action="{{ route('admin.textos.update') }}">
        @csrf @method('PUT')
        <input type="hidden" name="grupo" value="{{ $grupo }}">
        <table class="tx-tabla">
            <thead><tr><th>Clave</th><th>🇪🇸 Español</th><th>🇺🇸 English</th></tr></thead>
            <tbody>
            @foreach ($filas as $f)
                <tr>
                    <td>
                        <div class="tx-clave">{{ $f['clave'] }}</div>
                        @if ($f['modificado'])
                            <span class="tx-mod">Modificado</span><br>
                            <button type="submit" form="restaurar-{{ $loop->index }}" class="tx-restaurar"><i class="fas fa-rotate-left"></i> Restaurar original</button>
                        @endif
                    </td>
                    @foreach (['es', 'en'] as $idioma)
                        <td>
                            <textarea name="textos[{{ $idioma }}][{{ $f['clave'] }}]" rows="{{ max(1, (int) ceil(mb_strlen($f[$idioma]['valor']) / 48)) }}" class="{{ $f[$idioma]['cambiado'] ? 'cambiado' : '' }}">{{ $f[$idioma]['valor'] }}</textarea>
                            @if ($f[$idioma]['cambiado'])
                                <div class="tx-orig">Original: {{ $f[$idioma]['original'] }}</div>
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endforeach
            </tbody>
        </table>

        @if ($filas->lastPage() > 1)
            <div class="tx-pag">
                @for ($p = 1; $p <= $filas->lastPage(); $p++)
                    @if ($p === $filas->currentPage())
                        <span class="on">{{ $p }}</span>
                    @else
                        <a href="{{ $filas->url($p) }}">{{ $p }}</a>
                    @endif
                @endfor
            </div>
        @endif

        <div class="tx-guardar">
            <button class="btn" type="submit" style="width:auto;margin:0;padding:12px 26px;"><i class="fas fa-floppy-disk"></i> Guardar textos de esta página</button>
            <span style="color:#777;font-size:12px;">{{ $filas->total() }} textos · {{ $ambito === 'app' ? 'la app los descarga al abrirse' : 'se ven al recargar el sitio' }}</span>
        </div>
    </form>

    {{-- Formularios de "restaurar" (fuera del formulario principal) --}}
    @foreach ($filas as $f)
        @if ($f['modificado'])
            <form id="restaurar-{{ $loop->index }}" method="POST" action="{{ route('admin.textos.restaurar') }}" onsubmit="return confirm('¿Volver al texto original de {{ $f['clave'] }}?')">
                @csrf
                <input type="hidden" name="grupo" value="{{ $grupo }}">
                <input type="hidden" name="clave" value="{{ $f['clave'] }}">
            </form>
        @endif
    @endforeach
@endif
@endsection
