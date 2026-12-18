@extends('layouts.admin')

@section('title', 'Equipo y roles')
@section('titulo_pagina', 'Equipo y roles')

@use('App\Support\Permisos')
@php
    $colores = ['admin' => '#e05252', 'editor' => '#4ea3ff', 'vendedor' => '#1db954', 'analista' => '#e8b433'];
    $iconos = ['admin' => 'fas fa-user-shield', 'editor' => 'fas fa-pen-nib', 'vendedor' => 'fas fa-cash-register', 'analista' => 'fas fa-chart-pie'];
@endphp

@section('content')
<style>
.eq-roles{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin-bottom:18px}
@media(max-width:1000px){.eq-roles{grid-template-columns:repeat(2,1fr)}}
@media(max-width:560px){.eq-roles{grid-template-columns:1fr}}
.eq-rol{background:#181818;border:1px solid #242424;border-radius:12px;padding:14px 16px;border-top:3px solid var(--c)}
.eq-rol h3{margin:0;font-size:15px;color:#fff;display:flex;align-items:center;gap:8px}
.eq-rol h3 i{color:var(--c)}
.eq-rol h3 span{margin-left:auto;font-size:20px;font-weight:800}
.eq-rol p{color:#9a9a9a;font-size:12px;line-height:1.5;margin:6px 0 0}
.eq-barra{display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:12px;flex-wrap:wrap}
.eq-av{width:36px;height:36px;border-radius:50%;display:grid;place-items:center;font-weight:800;color:#000;flex-shrink:0}
.eq-quien{display:flex;align-items:center;gap:12px}
.eq-quien small{display:block;color:#8a8a8a;font-size:12px}
.eq-badge{display:inline-flex;align-items:center;gap:6px;font-size:12px;font-weight:700;padding:4px 10px;border-radius:999px;border:1px solid var(--c);color:var(--c)}
.eq-yo{font-size:11px;color:#8a8a8a;margin-left:6px}
.eq-matriz{background:#181818;border:1px solid #242424;border-radius:12px;padding:16px 18px;margin-top:22px;overflow-x:auto}
.eq-matriz h2{font-size:15px;margin:0 0 10px;color:#fff}
.eq-matriz table{width:100%;border-collapse:collapse;font-size:13px;min-width:560px}
.eq-matriz th,.eq-matriz td{padding:8px 10px;border-bottom:1px solid #222;text-align:center}
.eq-matriz th:first-child,.eq-matriz td:first-child{text-align:left;color:#ddd}
.eq-matriz th{color:#8a8a8a;font-size:11px;text-transform:uppercase;letter-spacing:.06em}
.m-todo{color:#1db954}.m-ver{color:#e8b433}.m-no{color:#444}
.eq-clave{background:#14281b;border:1px solid #1db954;border-radius:12px;padding:14px 16px;margin-bottom:16px;color:#ddd;font-size:14px;line-height:1.6}
.eq-clave code{background:#000;color:#1db954;padding:3px 8px;border-radius:6px;font-size:15px;user-select:all}
</style>

@if (session('clave'))
    <div class="eq-clave">
        <i class="fas fa-key" style="color:#1db954;"></i> <strong>Contraseña generada para {{ session('clave')['email'] }}:</strong>
        <code>{{ session('clave')['password'] }}</code>
        <div style="color:#9a9a9a;font-size:12px;">Cópiala y entrégala por un medio seguro: no se volverá a mostrar. La persona puede cambiarla en "Mi perfil" o con "¿Olvidaste tu contraseña?".</div>
    </div>
@endif

<div class="eq-roles">
    @foreach (Permisos::ROLES as $clave => $nombre)
        <div class="eq-rol" style="--c:{{ $colores[$clave] }};">
            <h3><i class="{{ $iconos[$clave] }}"></i> {{ $nombre }} <span>{{ $conteo[$clave] ?? 0 }}</span></h3>
            <p>{{ Permisos::DESCRIPCION[$clave] }}</p>
        </div>
    @endforeach
</div>

<div class="eq-barra">
    <p style="color:#9a9a9a;font-size:13px;margin:0;">Personas con acceso al administrador. Quitar el acceso no borra la cuenta: queda como cliente con sus compras.</p>
    <a class="btn" href="{{ route('admin.users.create') }}"><i class="fas fa-user-plus"></i> Agregar al equipo</a>
</div>

<table class="tabla">
    <thead><tr><th>Persona</th><th>Rol</th><th>Desde</th><th></th></tr></thead>
    <tbody>
        @foreach ($equipo as $u)
            @php $rol = $u->rolEquipo(); $c = $colores[$rol] ?? '#888'; @endphp
            <tr>
                <td>
                    <div class="eq-quien">
                        <span class="eq-av" style="background:{{ $c }};">{{ mb_strtoupper(mb_substr($u->name, 0, 1)) }}</span>
                        <span><strong>{{ $u->name }}</strong>@if ($u->id === auth()->id())<span class="eq-yo">(tú)</span>@endif<small>{{ $u->email }}</small></span>
                    </div>
                </td>
                <td><span class="eq-badge" style="--c:{{ $c }};"><i class="{{ $iconos[$rol] ?? 'fas fa-user' }}"></i> {{ Permisos::ROLES[$rol] ?? $rol }}</span></td>
                <td style="color:#9a9a9a;font-size:13px;">{{ $u->created_at?->format('d-m-Y') }}</td>
                <td style="text-align:right;white-space:nowrap;">
                    <a class="btn-sec btn-sm" href="{{ route('admin.users.edit', $u) }}"><i class="fas fa-pen"></i> Editar</a>
                    @if ($u->id !== auth()->id())
                        <form method="POST" action="{{ route('admin.users.destroy', $u) }}" style="display:inline" onsubmit="return confirm('¿Quitar el acceso al administrador a {{ $u->name }}? Su cuenta seguirá activa como cliente.');">
                            @csrf @method('DELETE')
                            <button class="btn-sec btn-sm" type="submit" style="border-color:#a33;color:#ffb4b4;">Quitar acceso</button>
                        </form>
                    @endif
                </td>
            </tr>
        @endforeach
    </tbody>
</table>

<div class="eq-matriz">
    <h2><i class="fas fa-table-cells" style="color:#1db954;margin-right:6px;"></i> Qué puede hacer cada rol</h2>
    <table>
        <thead><tr><th>Sección</th>@foreach (Permisos::ROLES as $nombre)<th>{{ $nombre }}</th>@endforeach</tr></thead>
        <tbody>
            @foreach (Permisos::SECCIONES as $sec => [$nombreSec])
                <tr>
                    <td>{{ $nombreSec }}</td>
                    @foreach (array_keys(Permisos::ROLES) as $rol)
                        @php $n = $rol === 'admin' ? 'todo' : (Permisos::MATRIZ[$rol][$sec] ?? null); @endphp
                        <td>
                            @if ($n === 'todo')<span class="m-todo"><i class="fas fa-circle-check"></i> Ver y editar</span>
                            @elseif ($n === 'ver')<span class="m-ver"><i class="fas fa-eye"></i> Solo ver</span>
                            @else<span class="m-no"><i class="fas fa-minus"></i></span>@endif
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
@endsection
