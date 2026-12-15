@extends('layouts.admin')

@section('title', 'Bonos de descuento')
@section('titulo_pagina', 'Bonos de descuento')

@php
    $dinero = fn ($v) => '$' . number_format((float) $v, 2);
    $colores = ['activo' => '#1db954', 'programado' => '#4ea3ff', 'vencido' => '#8a8a8a', 'agotado' => '#e8b433', 'inactivo' => '#e05252'];
@endphp

@section('content')
<style>
.bn-stats{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin-bottom:18px}
@media(max-width:900px){.bn-stats{grid-template-columns:repeat(2,1fr)}}
.bn-stat{background:#181818;border:1px solid #242424;border-radius:12px;padding:14px 16px}
.bn-stat span{display:block;color:#8a8a8a;font-size:12px}
.bn-stat strong{font-size:22px;color:#fff}
.bn-barra{display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-bottom:14px}
.bn-barra form{display:flex;gap:8px;flex:1;min-width:240px}
.bn-barra input{flex:1;background:#242424;border:1px solid #333;color:#fff;border-radius:8px;padding:9px 11px}
.bn-code{font-family:ui-monospace,Menlo,monospace;font-weight:800;letter-spacing:.05em;color:#fff;background:#242424;border:1px dashed #1db954;border-radius:6px;padding:3px 8px;display:inline-block}
.bn-est{font-size:12px;font-weight:700}
.bn-sub{color:#8a8a8a;font-size:12px;margin-top:3px}
</style>

<div class="bn-stats">
    <div class="bn-stat"><span>Bonos activos</span><strong>{{ number_format($resumen['activos']) }}</strong></div>
    <div class="bn-stat"><span>Veces usados (pedidos pagados)</span><strong>{{ number_format($resumen['usos']) }}</strong></div>
    <div class="bn-stat"><span>Total descontado</span><strong>{{ $dinero($resumen['descontado']) }}</strong></div>
    <div class="bn-stat"><span>Ventas con bono</span><strong>{{ $dinero($resumen['vendido']) }}</strong></div>
</div>

<div class="bn-barra">
    <form method="GET" action="{{ route('admin.coupons') }}">
        <input type="text" name="q" value="{{ $q }}" placeholder="Buscar por código o descripción">
        <button class="btn-sec btn-sm" type="submit"><i class="fas fa-magnifying-glass"></i> Buscar</button>
    </form>
    <a class="btn" href="{{ route('admin.coupons.create') }}"><i class="fas fa-plus"></i> Nuevo bono</a>
</div>

<table class="tabla">
    <thead><tr><th>Bono</th><th>Descuento</th><th>Para quién</th><th class="num">Usos</th><th>Vigencia</th><th>Estado</th><th></th></tr></thead>
    <tbody>
        @forelse ($bonos as $b)
            @php $estado = $b->estado(); @endphp
            <tr>
                <td>
                    <span class="bn-code">{{ $b->code }}</span>
                    @if ($b->description)<div class="bn-sub">{{ $b->description }}</div>@endif
                </td>
                <td>
                    <strong>{{ $b->resumen() }}</strong>
                    <div class="bn-sub">{{ \App\Models\Coupon::APLICA[$b->applies_to] ?? $b->applies_to }}@if ($b->min_amount) · mínimo {{ $dinero($b->min_amount) }}@endif</div>
                </td>
                <td>
                    @if ($b->audience === 'especificos')
                        {{ $b->users_count }} cliente(s) específico(s)
                    @else
                        {{ $b->audience === 'clientes' ? 'Solo clientes' : 'Todo el público' }}
                    @endif
                </td>
                <td class="num">
                    {{ number_format($b->usos_count) }}{{ $b->max_uses ? ' / ' . number_format($b->max_uses) : '' }}
                    @if ($b->descontado)<div class="bn-sub">−{{ $dinero($b->descontado) }}</div>@endif
                </td>
                <td style="font-size:13px;color:#b3b3b3;white-space:nowrap;">
                    {{ $b->starts_at ? $b->starts_at->format('d-m-Y') : 'Desde ya' }}<br>
                    {{ $b->expires_at ? 'hasta ' . $b->expires_at->format('d-m-Y') : 'sin vencimiento' }}
                </td>
                <td><span class="bn-est" style="color:{{ $colores[$estado] ?? '#ccc' }};">● {{ ucfirst($estado) }}</span></td>
                <td style="text-align:right;white-space:nowrap;">
                    <a class="btn-sec btn-sm" href="{{ route('admin.coupons.edit', $b) }}"><i class="fas fa-pen"></i> Editar</a>
                    <form method="POST" action="{{ route('admin.coupons.toggle', $b) }}" style="display:inline">
                        @csrf
                        <button class="btn-sec btn-sm" type="submit">{{ $b->active ? 'Desactivar' : 'Activar' }}</button>
                    </form>
                    <form method="POST" action="{{ route('admin.coupons.destroy', $b) }}" style="display:inline" onsubmit="return confirm('¿Eliminar el bono {{ $b->code }}? Los pedidos que ya lo usaron conservan su descuento.');">
                        @csrf @method('DELETE')
                        <button class="btn-sec btn-sm" type="submit" style="border-color:#a33;color:#ffb4b4;">Eliminar</button>
                    </form>
                </td>
            </tr>
        @empty
            <tr><td colspan="7">{{ $q !== '' ? 'Ningún bono coincide con la búsqueda.' : 'Aún no hay bonos. Crea el primero con "Nuevo bono".' }}</td></tr>
        @endforelse
    </tbody>
</table>
<div style="margin-top:14px;">{{ $bonos->links() }}</div>
@endsection
