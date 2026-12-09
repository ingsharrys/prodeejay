@extends('layouts.admin')

@section('title', 'Pagos')
@section('titulo_pagina', 'Pasarelas de pago')

@section('content')
<style>
    .pg-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(340px,1fr)); gap:18px; max-width:1100px; }
    .pg-grid .form { margin:0; max-width:none; }
    .pg-grid .form select { width:100%; background:#242424; border:1px solid #333; color:#fff; border-radius:8px; padding:11px 14px; font-size:14px; outline:none; }
    .pg-grid .form select:focus { border-color:#1db954; }
    .pg-estado { border-radius:10px; padding:10px 12px; font-size:13px; margin:0 0 14px; }
    .pg-estado.ok { background:rgba(29,185,84,.12); color:#1ed760; }
    .pg-estado.mal { background:rgba(233,20,41,.12); color:#ff6b7a; }
    .pg-estado.nada { background:#242424; color:#b3b3b3; }
    .pg-ayuda { color:#8a8a8a; font-size:12px; line-height:1.5; margin:6px 0 0; }
    .pg-ayuda code { background:#2a2a2a; padding:1px 5px; border-radius:4px; }
    .pg-guardado { color:#b3b3b3; font-size:12px; margin-left:6px; }
</style>

<p style="color:#b3b3b3;font-size:13px;max-width:760px;margin:0 0 18px;">
    Pega aquí las credenciales de cada pasarela. Las claves secretas se guardan cifradas y no se vuelven a mostrar:
    para cambiarlas escribe la nueva; si dejas el campo vacío se conserva la actual.
    Usa <strong>Sandbox</strong> para probar con tarjetas de prueba y <strong>Producción</strong> para cobrar de verdad.
</p>

<div class="pg-grid">
    {{-- ───────── Square ───────── --}}
    <div class="form">
        <h2 style="font-size:16px;margin:0 0 12px;color:#fff;"><i class="fas fa-credit-card" style="color:#1db954;"></i> Square (tarjeta)</h2>

        @php $p = $square['prueba']; @endphp
        <div class="pg-estado {{ $p === null ? 'nada' : ($p['ok'] ? 'ok' : 'mal') }}">
            <i class="fas {{ $p === null ? 'fa-circle-info' : ($p['ok'] ? 'fa-circle-check' : 'fa-triangle-exclamation') }}"></i>
            {{ $p === null ? 'Sin configurar: el pago con tarjeta no aparece en el checkout.' : $p['mensaje'] }}
        </div>

        <form method="POST" action="{{ route('admin.payments.update') }}" autocomplete="off">
            @csrf @method('PUT')
            <input type="hidden" name="pasarela" value="square">

            <label>Modo</label>
            <select name="mode">
                <option value="sandbox" @selected($square['mode'] === 'sandbox')>Sandbox (pruebas)</option>
                <option value="live" @selected($square['mode'] === 'live')>Producción (cobros reales)</option>
            </select>

            <label>Access Token
                @if ($square['token'])
                    <span class="pg-guardado">guardado: {{ $square['token'] }}{{ $square['token_origen'] === 'env' ? ' (desde .env)' : '' }}</span>
                @endif
            </label>
            <input type="password" name="token" autocomplete="new-password" placeholder="{{ $square['token'] ? 'Déjalo vacío para conservar el actual' : 'EAAA…' }}">

            <label>Ubicación (Location ID)</label>
            @if ($p && count($p['ubicaciones']))
                <select name="location">
                    <option value="">— Elige una ubicación —</option>
                    @foreach ($p['ubicaciones'] as $u)
                        <option value="{{ $u['id'] }}" @selected($square['location'] === $u['id'])>{{ $u['nombre'] }} ({{ $u['id'] }})</option>
                    @endforeach
                </select>
            @else
                <input type="text" name="location" value="{{ $square['location'] }}" placeholder="Se llena solo al guardar un token válido">
            @endif

            <p class="pg-ayuda">
                Dónde sacarlo: <strong>developer.squareup.com</strong> → <em>Applications</em> → crea o abre tu app →
                <em>Credentials</em>. Elige arriba <em>Sandbox</em> o <em>Production</em> y copia el <code>Access token</code>.
                Al guardarlo, aquí aparecen tus ubicaciones para elegir.
            </p>

            <button class="btn" type="submit">Guardar Square</button>
        </form>

        @if ($square['token_origen'] === 'admin')
            <form method="POST" action="{{ route('admin.payments.update') }}" onsubmit="return confirm('¿Quitar las credenciales de Square? Se dejará de cobrar con tarjeta.')" style="margin-top:8px;">
                @csrf @method('PUT')
                <input type="hidden" name="pasarela" value="square"><input type="hidden" name="mode" value="sandbox"><input type="hidden" name="quitar" value="1">
                <button type="submit" style="background:none;border:0;color:#ff6b7a;font-size:12px;cursor:pointer;padding:0;"><i class="fas fa-trash"></i> Quitar credenciales de Square</button>
            </form>
        @endif
    </div>

    {{-- ───────── PayPal ───────── --}}
    <div class="form">
        <h2 style="font-size:16px;margin:0 0 12px;color:#fff;"><i class="fab fa-paypal" style="color:#1db954;"></i> PayPal</h2>

        @php $q = $paypal['prueba']; @endphp
        <div class="pg-estado {{ $q === null ? 'nada' : ($q['ok'] ? 'ok' : 'mal') }}">
            <i class="fas {{ $q === null ? 'fa-circle-info' : ($q['ok'] ? 'fa-circle-check' : 'fa-triangle-exclamation') }}"></i>
            {{ $q === null ? 'Sin configurar: PayPal no aparece en el checkout.' : $q['mensaje'] }}
        </div>

        <form method="POST" action="{{ route('admin.payments.update') }}" autocomplete="off">
            @csrf @method('PUT')
            <input type="hidden" name="pasarela" value="paypal">

            <label>Modo</label>
            <select name="mode">
                <option value="sandbox" @selected($paypal['mode'] === 'sandbox')>Sandbox (pruebas)</option>
                <option value="live" @selected($paypal['mode'] === 'live')>Live (cobros reales)</option>
            </select>

            <label>Client ID</label>
            <input type="text" name="client_id" value="{{ $paypal['client_id'] }}" placeholder="A…">

            <label>Secret
                @if ($paypal['secret'])
                    <span class="pg-guardado">guardado: {{ $paypal['secret'] }}{{ $paypal['secret_origen'] === 'env' ? ' (desde .env)' : '' }}</span>
                @endif
            </label>
            <input type="password" name="secret" autocomplete="new-password" placeholder="{{ $paypal['secret'] ? 'Déjalo vacío para conservar el actual' : 'E…' }}">

            <p class="pg-ayuda">
                Dónde sacarlo: <strong>developer.paypal.com</strong> → <em>Apps &amp; Credentials</em> → elige Sandbox o Live →
                abre tu app y copia <code>Client ID</code> y <code>Secret</code>.
            </p>

            <button class="btn" type="submit">Guardar PayPal</button>
        </form>

        @if ($paypal['secret_origen'] === 'admin')
            <form method="POST" action="{{ route('admin.payments.update') }}" onsubmit="return confirm('¿Quitar las credenciales de PayPal? Se dejará de cobrar con PayPal.')" style="margin-top:8px;">
                @csrf @method('PUT')
                <input type="hidden" name="pasarela" value="paypal"><input type="hidden" name="mode" value="sandbox"><input type="hidden" name="quitar" value="1">
                <button type="submit" style="background:none;border:0;color:#ff6b7a;font-size:12px;cursor:pointer;padding:0;"><i class="fas fa-trash"></i> Quitar credenciales de PayPal</button>
            </form>
        @endif
    </div>
</div>

<p style="color:#666;font-size:12px;margin-top:16px;max-width:760px;">
    El porcentaje de impuesto de cada método se configura en <a href="{{ route('admin.taxes') }}" style="color:#1db954;">Impuestos</a>.
</p>
@endsection
