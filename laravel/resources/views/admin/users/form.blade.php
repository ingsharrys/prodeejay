@extends('layouts.admin')

@section('title', $usuario->exists ? 'Editar miembro del equipo' : 'Agregar al equipo')
@section('titulo_pagina', $usuario->exists ? 'Editar a ' . $usuario->name : 'Agregar al equipo')

@use('App\Support\Permisos')
@php
    $iconos = ['admin' => 'fas fa-user-shield', 'editor' => 'fas fa-pen-nib', 'vendedor' => 'fas fa-cash-register', 'analista' => 'fas fa-chart-pie'];
    $rolActual = old('role', $usuario->exists ? $usuario->rolEquipo() : 'editor');
@endphp

@section('content')
<style>
.uf{max-width:820px}
.uf-caja{background:#181818;border:1px solid #242424;border-radius:12px;padding:18px 20px;margin-bottom:16px}
.uf-caja h2{font-size:15px;margin:0 0 12px;color:#fff}
.uf-caja h2 i{color:#1db954;margin-right:6px}
.uf-caja label.et{color:#b3b3b3;font-size:12px;display:block;margin:10px 0 4px}
.uf-caja input[type=text],.uf-caja input[type=email]{width:100%;background:#242424;border:1px solid #333;color:#fff;border-radius:8px;padding:10px 12px;font-size:14px;box-sizing:border-box}
.uf-dos{display:grid;grid-template-columns:1fr 1fr;gap:0 14px}
@media(max-width:700px){.uf-dos{grid-template-columns:1fr}}
.uf-roles{display:grid;grid-template-columns:1fr 1fr;gap:10px}
@media(max-width:700px){.uf-roles{grid-template-columns:1fr}}
.uf-roles label{display:flex;gap:12px;background:#242424;border:1px solid #333;border-radius:10px;padding:14px;cursor:pointer}
.uf-roles label:has(input:checked){border-color:#1db954;box-shadow:0 0 0 1px #1db954;background:rgba(29,185,84,.08)}
.uf-roles input{display:none}
.uf-roles i{color:#1db954;font-size:20px;margin-top:2px;width:22px;text-align:center}
.uf-roles strong{color:#fff;display:block}
.uf-roles span{color:#9a9a9a;font-size:12px;line-height:1.45}
.uf-ayuda{color:#8a8a8a;font-size:12px;margin:6px 0 0;line-height:1.5}
.uf-clave{display:flex;gap:8px}
.uf-clave input{font-family:ui-monospace,Menlo,monospace}
</style>

<form class="uf" method="POST" action="{{ $usuario->exists ? route('admin.users.update', $usuario) : route('admin.users.store') }}">
    @csrf
    @if ($usuario->exists) @method('PUT') @endif

    <div class="uf-caja">
        <h2><i class="fas fa-id-badge"></i> Datos de la persona</h2>
        <div class="uf-dos">
            <div>
                <label class="et">Nombre</label>
                <input type="text" name="name" maxlength="120" value="{{ old('name', $usuario->name) }}" required>
            </div>
            <div>
                <label class="et">Correo (con el que inicia sesión)</label>
                <input type="email" name="email" maxlength="190" value="{{ old('email', $usuario->email) }}" required>
            </div>
        </div>
        @unless ($usuario->exists)
            <p class="uf-ayuda">Si el correo ya tiene cuenta de cliente en el sitio, se le da el rol elegido y conserva sus compras.</p>
        @endunless
    </div>

    <div class="uf-caja">
        <h2><i class="fas fa-user-tag"></i> Rol</h2>
        <div class="uf-roles">
            @foreach (Permisos::ROLES as $clave => $nombre)
                <label>
                    <input type="radio" name="role" value="{{ $clave }}" @checked($rolActual === $clave)>
                    <i class="{{ $iconos[$clave] }}"></i>
                    <div><strong>{{ $nombre }}</strong><span>{{ Permisos::DESCRIPCION[$clave] }}</span></div>
                </label>
            @endforeach
        </div>
    </div>

    <div class="uf-caja">
        <h2><i class="fas fa-key"></i> Contraseña</h2>
        <label class="et">{{ $usuario->exists ? 'Nueva contraseña (déjala vacía para no cambiarla)' : 'Contraseña (déjala vacía y se genera una segura)' }}</label>
        <div class="uf-clave">
            <input type="text" name="password" id="uClave" minlength="8" maxlength="100" autocomplete="new-password" placeholder="{{ $usuario->exists ? 'Sin cambios' : 'Se generará automáticamente' }}">
            <button type="button" class="btn-sec btn-sm" id="uGenerar"><i class="fas fa-shuffle"></i> Generar</button>
        </div>
        <p class="uf-ayuda">Mínimo 8 caracteres. Entrégala por un medio seguro; la persona puede cambiarla luego en "Mi perfil".</p>
    </div>

    <div style="display:flex;gap:10px;flex-wrap:wrap;">
        <button class="btn" type="submit"><i class="fas fa-floppy-disk"></i> {{ $usuario->exists ? 'Guardar cambios' : 'Agregar al equipo' }}</button>
        <a class="btn-sec" href="{{ route('admin.users') }}">Cancelar</a>
    </div>
</form>

<script>
document.getElementById('uGenerar').addEventListener('click', function () {
    const abc = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
    const n = new Uint32Array(12);
    crypto.getRandomValues(n);
    document.getElementById('uClave').value = Array.from(n, x => abc[x % abc.length]).join('');
});
</script>
@endsection
