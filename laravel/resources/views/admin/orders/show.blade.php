@extends('layouts.admin')

@section('title', 'Pedido #'.$order->id)
@section('titulo_pagina', 'Pedido #'.$order->id)

@section('content')
@php
    $nombre = $order->customer_name ?? $user?->name ?? 'Invitado';
    $correo = $order->customer_email ?? $user?->email;
    $telefono = $order->customer_phone;
    $soloDigitos = $telefono ? preg_replace('/\D+/', '', $telefono) : null;
    $dinero = fn ($v) => '$'.number_format((float) $v, 2);
    // WooCommerce guarda el país como código ("CO"): se muestra el nombre.
    $pais = $order->customer_country;
    if ($pais && strlen($pais) === 2 && class_exists(\Locale::class)) {
        $nombrePais = \Locale::getDisplayRegion('-'.strtoupper($pais), 'es');
        $pais = $nombrePais && $nombrePais !== strtoupper($pais) ? $nombrePais.' ('.strtoupper($pais).')' : strtoupper($pais);
    }
    $estados = [
        'paid' => ['Pagado', '#1db954'],
        'refunded' => ['Reembolsado', '#e0a800'],
        'pending' => ['Pendiente', '#b3b3b3'],
        'failed' => ['Fallido', '#ff6b7a'],
    ];
    [$estadoTexto, $estadoColor] = $estados[$order->status] ?? [ucfirst((string) $order->status), '#b3b3b3'];
@endphp
<style>
    .ped-acciones { display:flex; flex-wrap:wrap; gap:10px; align-items:center; margin:0 0 18px; }
    .ped-volver { color:#b3b3b3; text-decoration:none; font-size:13px; }
    .ped-volver:hover { color:#fff; }
    .ped-estado { display:inline-flex; align-items:center; gap:6px; font-weight:800; font-size:13px; padding:6px 12px; border-radius:99px; background:#181818; border:1px solid currentColor; }
    .ped-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(300px,1fr)); gap:16px; margin-bottom:16px; }
    .ped-caja { background:#181818; border:1px solid #242424; border-radius:12px; padding:18px 20px; }
    .ped-caja h2 { font-size:13px; text-transform:uppercase; letter-spacing:1px; color:#b3b3b3; margin:0 0 14px; font-weight:700; }
    .ped-caja h2 i { color:#1db954; margin-right:6px; }
    .ped-fila { display:flex; justify-content:space-between; gap:14px; padding:7px 0; border-bottom:1px solid #222; font-size:14px; }
    .ped-fila:last-child { border-bottom:0; }
    .ped-fila span:first-child { color:#8a8a8a; }
    .ped-fila span:last-child { text-align:right; word-break:break-word; }
    .ped-cliente { font-size:20px; font-weight:800; margin:0 0 4px; }
    .ped-contacto { display:flex; flex-wrap:wrap; gap:8px; margin:12px 0 6px; }
    .ped-contacto a { display:inline-flex; align-items:center; gap:6px; background:#242424; border:1px solid #333; color:#fff; border-radius:99px; padding:7px 13px; font-size:13px; text-decoration:none; }
    .ped-contacto a:hover { border-color:#1db954; color:#1db954; }
    .ped-total { font-size:26px; font-weight:800; color:#1db954; }
    .ped-mono { font-family:ui-monospace,Menlo,monospace; font-size:12px; }
    @media print {
        .adm-side, .ped-acciones .ped-volver, .ped-imprimir, .ped-contacto { display:none !important; }
        .ped-caja { border-color:#ccc; }
    }
</style>

<div class="ped-acciones">
    <a class="ped-volver" href="{{ url()->previous() !== url()->current() ? url()->previous() : route('admin.orders') }}"><i class="fas fa-arrow-left"></i> Volver a pedidos</a>
    <span class="ped-estado" style="color:{{ $estadoColor }};">● {{ $estadoTexto }}</span>
    <span style="color:#8a8a8a;font-size:13px;">{{ $order->paid_at ? 'Pagado el '.$order->paid_at->format('d-m-Y H:i') : 'Creado el '.$order->created_at?->format('d-m-Y H:i') }}</span>
    <button type="button" class="btn ped-imprimir" style="margin-left:auto;width:auto;padding:9px 18px;" onclick="window.print()"><i class="fas fa-print"></i> Imprimir</button>
</div>

<div class="ped-grid">
    {{-- ───────── Cliente ───────── --}}
    <div class="ped-caja">
        <h2><i class="fas fa-user"></i> Cliente</h2>
        <p class="ped-cliente">{{ $nombre }}</p>
        @if ($correo)<div style="color:#b3b3b3;">{{ $correo }}</div>@endif

        <div class="ped-contacto">
            @if ($correo)<a href="mailto:{{ $correo }}?subject={{ rawurlencode('Tu pedido #'.$order->id.' en Prodeejay Remix') }}"><i class="fas fa-envelope"></i> Escribir correo</a>@endif
            @if ($soloDigitos)
                <a href="tel:{{ $telefono }}"><i class="fas fa-phone"></i> Llamar</a>
                <a href="https://wa.me/{{ $soloDigitos }}" target="_blank" rel="noopener"><i class="fab fa-whatsapp"></i> WhatsApp</a>
            @endif
        </div>

        <div class="ped-fila"><span>Teléfono</span><span>{{ $telefono ?: '—' }}</span></div>
        <div class="ped-fila"><span>País</span><span>{{ $pais ?: '—' }}</span></div>
        <div class="ped-fila"><span>Dirección</span><span>{{ $order->customer_address ?: '—' }}</span></div>
        @if ($user)
            <div class="ped-fila"><span>Cuenta</span><span>#{{ $user->id }} · {{ $user->email }}</span></div>
            <div class="ped-fila"><span>Cliente desde</span><span>{{ $user->created_at?->format('d-m-Y') ?? '—' }}</span></div>
            <div class="ped-fila"><span>Idioma</span><span>{{ $user->locale === 'en' ? 'English' : 'Español' }}</span></div>
            <div class="ped-fila"><span>Plan actual</span><span>
                @if ($cliente['plan'])
                    <strong style="color:#1db954;">{{ $cliente['plan']->name }}</strong>{{ $user->plan_expires_at ? ' · vence '.$user->plan_expires_at->format('d-m-Y') : '' }}
                @else
                    Sin plan
                @endif
            </span></div>
            <div class="ped-fila"><span>Compras pagadas</span><span>{{ $cliente['pedidos'] }} · {{ $dinero($cliente['gastado']) }} en total</span></div>
            <div class="ped-fila"><span>Descargas con su plan</span><span>{{ $cliente['descargas'] }}</span></div>
            <p style="margin:12px 0 0;"><a href="{{ route('admin.orders', ['q' => $user->email]) }}" style="color:#1db954;font-size:13px;"><i class="fas fa-list"></i> Ver todos sus pedidos</a></p>
        @else
            <div class="ped-fila"><span>Cuenta</span><span>Compró sin cuenta registrada</span></div>
        @endif
    </div>

    {{-- ───────── Pago ───────── --}}
    <div class="ped-caja">
        <h2><i class="fas fa-credit-card"></i> Pago</h2>
        <div class="ped-total">{{ $dinero($order->total) }} <span style="font-size:13px;color:#8a8a8a;font-weight:600;">{{ strtoupper($order->currency ?? 'usd') }}</span></div>
        <div class="ped-fila" style="margin-top:8px;"><span>Método</span><span>{{ $order->payment_title ?? ucfirst($order->payment_method ?? '—') }}</span></div>
        <div class="ped-fila"><span>Subtotal</span><span>{{ $dinero($order->subtotal ?? $order->total) }}</span></div>
        @if ((float) $order->discount_amount > 0 || $order->coupon_code)
            <div class="ped-fila"><span>Bono</span><span style="color:#1db954;">
                @if ($order->coupon)
                    <a href="{{ route('admin.coupons.edit', $order->coupon) }}" style="color:#1db954;">{{ $order->coupon_code }}</a>
                @else {{ $order->coupon_code }} @endif
                · −{{ $dinero($order->discount_amount) }}
            </span></div>
        @endif
        <div class="ped-fila"><span>Impuesto</span><span>
            @if ((float) $order->tax_amount > 0)
                {{ $dinero($order->tax_amount) }} ({{ rtrim(rtrim(number_format((float) $order->tax_pct, 3), '0'), '.') }}%)
            @else — @endif
        </span></div>
        <div class="ped-fila"><span>Total</span><span><strong>{{ $dinero($order->total) }}</strong></span></div>
        <div class="ped-fila"><span>Creado</span><span>{{ $order->created_at?->format('d-m-Y H:i') ?? '—' }}</span></div>
        <div class="ped-fila"><span>Pagado</span><span>{{ $order->paid_at?->format('d-m-Y H:i') ?? '—' }}</span></div>
        @foreach ($referencias as $etiqueta => $valor)
            <div class="ped-fila"><span>{{ $etiqueta }}</span><span class="ped-mono">{{ $valor }}</span></div>
        @endforeach
    </div>
</div>

{{-- ───────── Artículos ───────── --}}
<div class="ped-caja">
    <h2><i class="fas fa-music"></i> Artículos ({{ $order->items->count() + ($order->esSuscripcion() ? 1 : 0) }})</h2>
    <table class="tabla" style="margin:0;">
        <thead>
            <tr><th>#</th><th>Artículo</th><th>DJ</th><th>Tipo</th><th class="num">Precio</th><th></th></tr>
        </thead>
        <tbody>
            @if ($order->esSuscripcion())
                <tr>
                    <td>—</td>
                    <td><i class="fas fa-id-card" style="color:#1db954;"></i> Suscripción <strong>{{ $order->plan?->name ?? '—' }}</strong> × {{ $order->plan_months }} mes(es)</td>
                    <td>—</td>
                    <td>Plan</td>
                    <td class="num">{{ $dinero($order->subtotal ?? $order->total) }}</td>
                    <td></td>
                </tr>
            @endif
            @foreach ($order->items as $i => $item)
                <tr>
                    <td style="color:#8a8a8a;">{{ $i + 1 }}</td>
                    <td>
                        {{ $item->name }}
                        @if ($item->track?->genre)<br><span style="color:#8a8a8a;font-size:12px;">{{ $item->track->genre->name }}</span>@endif
                    </td>
                    <td style="color:#1db954;">{{ $item->track?->dj?->name ?? '—' }}</td>
                    <td>{{ $item->track ? ['audio' => 'Audio', 'video' => 'Video', 'pack' => 'Pack', 'set' => 'Set'][$item->track->type] ?? $item->track->type : 'Eliminado' }}</td>
                    <td class="num">{{ $dinero($item->price) }}{{ (int) $item->quantity > 1 ? ' × '.$item->quantity : '' }}</td>
                    <td>
                        @if ($item->track)
                            <a href="{{ route('admin.tracks.edit', $item->track) }}" style="color:#b3b3b3;font-size:12px;" title="Ver la canción"><i class="fas fa-pen"></i></a>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr><td colspan="4" class="num" style="color:#b3b3b3;">Total del pedido</td><td class="num"><strong>{{ $dinero($order->total) }}</strong></td><td></td></tr>
        </tfoot>
    </table>
</div>
@endsection
