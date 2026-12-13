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
    {{-- ───────── Compras dentro de la app (Apple / Google) ───────── --}}
    <div class="form" style="grid-column:1 / -1;">
        <h2 style="font-size:16px;margin:0 0 6px;color:#fff;"><i class="fab fa-apple" style="color:#1db954;"></i> <i class="fab fa-google-play" style="color:#1db954;"></i> Compras dentro de la app (Apple / Google)</h2>
        <p class="pg-ayuda" style="margin:0 0 12px;">
            Apple y Google exigen que la música y los planes que se compran <strong>dentro de la app</strong> se cobren con su sistema
            (cobran 15–30%). Se verifican con <strong>RevenueCat</strong>. Si esto está vacío, la app usa los pagos web (Square/PayPal).
            La página web sigue cobrando con Square/PayPal sin comisión.
        </p>

        @php $tp = $tienda['prueba']; @endphp
        <div class="pg-estado {{ $tp === null ? 'nada' : ($tp['ok'] && $tienda['activo'] ? 'ok' : 'mal') }}">
            {{ $tp === null ? 'Sin configurar: la app usa los pagos web.' : ($tp['ok'] && ! $tienda['activo'] ? 'Clave secreta correcta. Falta la clave pública de iOS o Android.' : $tp['mensaje']) }}
        </div>
        @if ($tienda['sin_producto']->isNotEmpty() && $tienda['activo'])
            <div class="pg-estado mal">
                Estas canciones no se podrán comprar en la app porque su precio no tiene producto:
                @foreach ($tienda['sin_producto'] as $sp) <strong>${{ number_format($sp['precio'], 2) }}</strong> ({{ $sp['total'] }}){{ $loop->last ? '' : ',' }} @endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('admin.payments.update') }}" autocomplete="off">
            @csrf @method('PUT')
            <input type="hidden" name="pasarela" value="tienda">
            <div class="pg-grid" style="grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:0 18px;">
                <div>
                    <label>Clave secreta de RevenueCat (sk_…)
                        @if ($tienda['secreto'])<span class="pg-guardado">guardado: {{ $tienda['secreto'] }}</span>@endif
                    </label>
                    <input type="password" name="rc_secret" autocomplete="new-password" placeholder="{{ $tienda['secreto'] ? 'Déjalo vacío para conservar la actual' : 'sk_…' }}">
                    <label>Clave pública iOS (appl_…)</label>
                    <input type="text" name="rc_ios" value="{{ $tienda['ios'] }}" placeholder="appl_…">
                    <label>Clave pública Android (goog_…)</label>
                    <input type="text" name="rc_android" value="{{ $tienda['android'] }}" placeholder="goog_…">
                    <label>Secreto del webhook
                        @if ($tienda['webhook'])<span class="pg-guardado">guardado: {{ $tienda['webhook'] }}</span>@endif
                    </label>
                    <div style="display:flex;gap:8px;">
                        <input type="text" name="rc_webhook" id="rc-webhook" placeholder="{{ $tienda['webhook'] ? 'Déjalo vacío para conservar el actual' : 'Una frase secreta larga' }}">
                        <button type="button" class="btn" style="width:auto;margin:0;padding:0 12px;" onclick="document.getElementById('rc-webhook').value=[...crypto.getRandomValues(new Uint8Array(24))].map(b=>b.toString(16).padStart(2,'0')).join('')">Generar</button>
                    </div>
                    <p class="pg-ayuda">
                        En RevenueCat → <em>Integrations → Webhooks</em>: URL <code>{{ $tienda['url_webhook'] }}</code>
                        y en <em>Authorization header value</em> pega este mismo secreto.
                    </p>
                </div>
                <div>
                    <label>Canciones: un producto por precio (consumible)</label>
                    <table style="width:100%;border-collapse:collapse;" id="tabla-niveles">
                        @foreach ($tienda['niveles'] as $i => $n)
                            <tr>
                                <td style="width:110px;padding:2px 6px 2px 0;"><input type="number" step="0.01" min="0.01" name="niveles[{{ $i }}][precio]" value="{{ $n['precio'] }}" placeholder="1.99"></td>
                                <td style="padding:2px 0;"><input type="text" name="niveles[{{ $i }}][producto]" value="{{ $n['producto'] }}" placeholder="cancion_199"></td>
                            </tr>
                        @endforeach
                    </table>
                    <button type="button" class="pg-guardado" style="background:none;border:0;color:#1db954;cursor:pointer;padding:6px 0;" onclick="(function(){const t=document.getElementById('tabla-niveles');const i=t.rows.length;t.insertAdjacentHTML('beforeend','<tr><td style=&quot;width:110px;padding:2px 6px 2px 0;&quot;><input type=&quot;number&quot; step=&quot;0.01&quot; min=&quot;0.01&quot; name=&quot;niveles['+i+'][precio]&quot; placeholder=&quot;2.49&quot;></td><td style=&quot;padding:2px 0;&quot;><input type=&quot;text&quot; name=&quot;niveles['+i+'][producto]&quot; placeholder=&quot;cancion_249&quot;></td></tr>');})()">+ Agregar precio</button>

                    <label style="margin-top:14px;">Planes: id de la suscripción en App Store / Google Play</label>
                    @foreach ($tienda['planes'] as $plan)
                        <div style="display:flex;align-items:center;gap:8px;margin:4px 0;">
                            <span style="min-width:120px;font-size:13px;color:#ddd;">{{ $plan->name }} (${{ number_format($plan->price, 2) }})</span>
                            <input type="text" name="planes[{{ $plan->id }}]" value="{{ $plan->store_product_id }}" placeholder="plan_{{ \Illuminate\Support\Str::slug($plan->name, '_') }}_mensual">
                        </div>
                    @endforeach
                    <p class="pg-ayuda">Usa el mismo id en App Store Connect, Google Play Console y RevenueCat.</p>
                </div>
            </div>
            <button class="btn" type="submit">Guardar compras en la app</button>
        </form>
        @if ($tienda['activo'])
            <form method="POST" action="{{ route('admin.payments.update') }}" onsubmit="return confirm('¿Desactivar las compras en la app? La app volverá a usar los pagos web.')" style="margin-top:8px;">
                @csrf @method('PUT')
                <input type="hidden" name="pasarela" value="tienda"><input type="hidden" name="quitar" value="1">
                <button type="submit" style="background:none;border:0;color:#ff6b7a;font-size:12px;cursor:pointer;padding:0;"><i class="fas fa-power-off"></i> Desactivar compras en la app</button>
            </form>
        @endif
    </div>
</div>

<p style="color:#666;font-size:12px;margin-top:16px;max-width:760px;">
    El porcentaje de impuesto de cada método se configura en <a href="{{ route('admin.taxes') }}" style="color:#1db954;">Impuestos</a>.
</p>
@endsection
