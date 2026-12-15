@extends('layouts.admin')

@section('title', $bono->exists ? 'Editar bono' : 'Nuevo bono')
@section('titulo_pagina', $bono->exists ? 'Editar bono ' . $bono->code : 'Nuevo bono de descuento')

@php
    $dinero = fn ($v) => '$' . number_format((float) $v, 2);
    $tipos = [
        'porcentaje' => ['fas fa-percent', 'Porcentaje', 'Ej: 20 % menos en el total.'],
        'monto'      => ['fas fa-dollar-sign', 'Monto fijo', 'Ej: US$ 5 menos en el total.'],
        'precio'     => ['fas fa-tag', 'Precio fijo', 'Ej: cada canción a US$ 0.99, o el plan a US$ 9.99 por mes.'],
    ];
    $audiencias = [
        'publico'     => ['fas fa-globe', 'Todo el público', 'Cualquier persona con cuenta que tenga el código.'],
        'clientes'    => ['fas fa-user-check', 'Solo clientes', 'Solo quienes ya compraron o se suscribieron antes.'],
        'especificos' => ['fas fa-user-tag', 'Clientes específicos', 'Solo los clientes que elijas abajo.'],
    ];
    $fecha = fn ($f) => $f ? $f->format('Y-m-d') : '';
    $clientesIniciales = old('users')
        ? \App\Models\User::whereIn('id', (array) old('users'))->get(['id', 'name', 'email'])
        : $clientes;
@endphp

@section('content')
<style>
.bf{display:grid;grid-template-columns:1fr 340px;gap:18px;align-items:start}
@media(max-width:1100px){.bf{grid-template-columns:1fr}}
.bf-caja{background:#181818;border:1px solid #242424;border-radius:12px;padding:18px 20px;margin-bottom:16px}
.bf-caja h2{font-size:15px;margin:0 0 12px;color:#fff}
.bf-caja h2 i{color:#1db954;margin-right:6px}
.bf-caja label.et{color:#b3b3b3;font-size:12px;display:block;margin:10px 0 4px}
.bf-caja input[type=text],.bf-caja input[type=number],.bf-caja input[type=date],.bf-caja input[type=search]{width:100%;background:#242424;border:1px solid #333;color:#fff;border-radius:8px;padding:9px 11px;font-size:14px;box-sizing:border-box}
.bf-ayuda{color:#8a8a8a;font-size:12px;margin:4px 0 0;line-height:1.5}
.bf-opc{display:grid;grid-template-columns:repeat(3,1fr);gap:10px}
@media(max-width:800px){.bf-opc{grid-template-columns:1fr}}
.bf-opc label{display:flex;flex-direction:column;gap:4px;background:#242424;border:1px solid #333;border-radius:10px;padding:12px 14px;cursor:pointer}
.bf-opc label:has(input:checked){border-color:#1db954;box-shadow:0 0 0 1px #1db954;background:rgba(29,185,84,.08)}
.bf-opc input{display:none}
.bf-opc strong{color:#fff;font-size:14px}
.bf-opc strong i{color:#1db954;margin-right:6px}
.bf-opc span{color:#8a8a8a;font-size:12px;line-height:1.4}
.bf-dos{display:grid;grid-template-columns:1fr 1fr;gap:0 14px}
.bf-tres{display:grid;grid-template-columns:1fr 1fr 1fr;gap:0 14px}
@media(max-width:800px){.bf-dos,.bf-tres{grid-template-columns:1fr}}
.bf-codigo{display:flex;gap:8px}
.bf-codigo input{font-family:ui-monospace,Menlo,monospace;font-weight:800;letter-spacing:.06em;text-transform:uppercase}
.bf-valor{display:flex;align-items:center;background:#242424;border:1px solid #333;border-radius:8px;overflow:hidden}
.bf-valor b{padding:0 12px;color:#1db954}
.bf-valor input{border:none !important;border-radius:0 !important}
.bf-chips{display:flex;flex-wrap:wrap;gap:8px;margin-top:10px}
.bf-chip{display:flex;align-items:center;gap:8px;background:#242424;border:1px solid #333;border-radius:999px;padding:6px 8px 6px 12px;font-size:13px;color:#fff}
.bf-chip small{color:#8a8a8a}
.bf-chip button{background:#333;border:none;color:#fff;border-radius:50%;width:22px;height:22px;cursor:pointer}
.bf-busca{position:relative}
.bf-res{position:absolute;left:0;right:0;top:100%;background:#202020;border:1px solid #333;border-radius:8px;margin-top:4px;z-index:20;max-height:260px;overflow:auto;display:none}
.bf-res div{padding:9px 12px;cursor:pointer;font-size:13px;color:#fff;border-bottom:1px solid #2a2a2a}
.bf-res div:hover{background:#2a2a2a}
.bf-res small{color:#8a8a8a;margin-left:6px}
.bf-prev{border:2px dashed #1db954;border-radius:14px;padding:18px;background:rgba(29,185,84,.07);text-align:center}
.bf-prev .c{font-family:ui-monospace,Menlo,monospace;font-size:24px;font-weight:800;letter-spacing:.08em;color:#fff}
.bf-prev .d{color:#1db954;font-weight:800;font-size:18px;margin-top:6px}
.bf-prev .m{color:#b3b3b3;font-size:12px;margin-top:8px;line-height:1.6}
.interruptor{display:flex;gap:10px;align-items:flex-start;color:#ddd;font-size:14px;cursor:pointer}
.interruptor input{width:auto;margin-top:3px}
</style>

<form method="POST" action="{{ $bono->exists ? route('admin.coupons.update', $bono) : route('admin.coupons.store') }}" id="bonoForm">
    @csrf
    @if ($bono->exists) @method('PUT') @endif

    <div class="bf">
        <div>
            <div class="bf-caja">
                <h2><i class="fas fa-ticket"></i> Código</h2>
                <div class="bf-codigo">
                    <input type="text" name="code" id="bCode" maxlength="40" value="{{ old('code', $bono->code ?: $sugerido) }}" placeholder="VERANO20">
                    <button type="button" class="btn-sec btn-sm" id="bGenerar"><i class="fas fa-shuffle"></i> Generar</button>
                </div>
                <p class="bf-ayuda">El código que el cliente escribe al pagar. Letras, números y guiones, sin espacios (se guarda en mayúsculas).</p>
                <label class="et">Descripción interna (opcional)</label>
                <input type="text" name="description" maxlength="255" value="{{ old('description', $bono->description) }}" placeholder="Ej: Promoción de diciembre para clientes frecuentes">
            </div>

            <div class="bf-caja">
                <h2><i class="fas fa-percent"></i> Tipo de descuento</h2>
                <div class="bf-opc">
                    @foreach ($tipos as $clave => [$ico, $titulo, $ayuda])
                        <label><input type="radio" name="type" value="{{ $clave }}" @checked(old('type', $bono->type) === $clave)>
                            <strong><i class="{{ $ico }}"></i>{{ $titulo }}</strong><span>{{ $ayuda }}</span></label>
                    @endforeach
                </div>
                <div class="bf-dos">
                    <div>
                        <label class="et" id="bValorEt">Valor</label>
                        <div class="bf-valor"><b id="bPre">%</b><input type="number" name="value" id="bValor" step="0.01" min="0" value="{{ old('value', $bono->value !== null ? (float) $bono->value : '') }}" required></div>
                    </div>
                    <div>
                        <label class="et">Aplica a</label>
                        <div class="bf-opc" style="grid-template-columns:1fr;gap:6px;">
                            @foreach (\App\Models\Coupon::APLICA as $clave => $titulo)
                                <label style="flex-direction:row;align-items:center;padding:9px 12px;"><input type="radio" name="applies_to" value="{{ $clave }}" @checked(old('applies_to', $bono->applies_to) === $clave)><strong style="font-size:13px;">{{ $titulo }}</strong></label>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>

            <div class="bf-caja">
                <h2><i class="fas fa-users"></i> Para quién</h2>
                <div class="bf-opc">
                    @foreach ($audiencias as $clave => [$ico, $titulo, $ayuda])
                        <label><input type="radio" name="audience" value="{{ $clave }}" @checked(old('audience', $bono->audience) === $clave)>
                            <strong><i class="{{ $ico }}"></i>{{ $titulo }}</strong><span>{{ $ayuda }}</span></label>
                    @endforeach
                </div>

                <div id="bClientes" style="margin-top:14px;">
                    <label class="et">Clientes que pueden usar este bono</label>
                    <div class="bf-busca">
                        <input type="search" id="bBuscar" placeholder="Busca por nombre o correo…" autocomplete="off">
                        <div class="bf-res" id="bRes"></div>
                    </div>
                    <div class="bf-chips" id="bChips">
                        @foreach ($clientesIniciales as $c)
                            <span class="bf-chip" data-id="{{ $c->id }}">{{ $c->name }} <small>{{ $c->email }}</small><input type="hidden" name="users[]" value="{{ $c->id }}"><button type="button" title="Quitar">×</button></span>
                        @endforeach
                    </div>
                    <p class="bf-ayuda">Los clientes elegidos verán el bono en "Mi cuenta → Mis bonos de descuento".</p>
                </div>
            </div>

            <div class="bf-caja">
                <h2><i class="fas fa-sliders"></i> Límites y vigencia</h2>
                <div class="bf-tres">
                    <div>
                        <label class="et">Compra mínima (US$)</label>
                        <input type="number" name="min_amount" step="0.01" min="0" value="{{ old('min_amount', $bono->min_amount !== null ? (float) $bono->min_amount : '') }}" placeholder="Sin mínimo">
                    </div>
                    <div>
                        <label class="et">Usos en total</label>
                        <input type="number" name="max_uses" min="1" value="{{ old('max_uses', $bono->max_uses) }}" placeholder="Ilimitados">
                    </div>
                    <div>
                        <label class="et">Usos por cliente</label>
                        <input type="number" name="max_uses_per_user" min="1" value="{{ old('max_uses_per_user', $bono->max_uses_per_user) }}" placeholder="Ilimitados">
                    </div>
                    <div>
                        <label class="et">Válido desde</label>
                        <input type="date" name="starts_at" value="{{ old('starts_at', $fecha($bono->starts_at)) }}">
                    </div>
                    <div>
                        <label class="et">Válido hasta</label>
                        <input type="date" name="expires_at" value="{{ old('expires_at', $fecha($bono->expires_at)) }}">
                    </div>
                </div>
                <p class="bf-ayuda">Deja en blanco lo que no quieras limitar. Solo cuentan los usos de pedidos pagados.</p>
                <label class="interruptor" style="margin-top:14px;">
                    <input type="checkbox" name="active" value="1" @checked(old('active', $bono->active))>
                    <span><strong>Bono activo</strong><br><span style="color:#8a8a8a;font-size:12px;">Desactívalo para pausarlo sin borrarlo.</span></span>
                </label>
            </div>

            <div style="display:flex;gap:10px;flex-wrap:wrap;">
                <button class="btn" type="submit"><i class="fas fa-floppy-disk"></i> {{ $bono->exists ? 'Guardar cambios' : 'Crear bono' }}</button>
                <a class="btn-sec" href="{{ route('admin.coupons') }}">Cancelar</a>
            </div>
        </div>

        <div style="position:sticky;top:20px;">
            <div class="bf-caja">
                <h2><i class="fas fa-eye"></i> Así lo verá el cliente</h2>
                <div class="bf-prev">
                    <div class="c" id="pCode"></div>
                    <div class="d" id="pDesc"></div>
                    <div class="m" id="pMeta"></div>
                </div>
                <div id="pEjemplo" class="bf-ayuda" style="margin-top:12px;"></div>
            </div>

            @if ($bono->exists)
                <div class="bf-caja">
                    <h2><i class="fas fa-receipt"></i> Pedidos con este bono</h2>
                    @forelse ($pedidos as $p)
                        <div style="display:flex;justify-content:space-between;gap:10px;padding:8px 0;border-bottom:1px solid #242424;font-size:13px;">
                            <span><a href="{{ route('admin.orders.show', $p) }}" style="color:#1db954;">#{{ $p->id }}</a> {{ $p->customer_name ?: $p->user?->name }}<br><small style="color:#8a8a8a;">{{ $p->paid_at?->format('d-m-Y H:i') }}</small></span>
                            <span style="text-align:right;">{{ $dinero($p->total) }}<br><small style="color:#1db954;">−{{ $dinero($p->discount_amount) }}</small></span>
                        </div>
                    @empty
                        <p class="bf-ayuda">Todavía nadie lo ha usado.</p>
                    @endforelse
                </div>
            @endif
        </div>
    </div>
</form>

<script>
(function () {
    const f = document.getElementById('bonoForm');
    const val = n => (f.querySelector('[name=' + n + ']:checked') || {}).value;
    const code = document.getElementById('bCode');
    const valor = document.getElementById('bValor');

    document.getElementById('bGenerar').addEventListener('click', () => {
        const abc = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        let c = '';
        for (let i = 0; i < 8; i++) c += abc[Math.floor(Math.random() * abc.length)];
        code.value = c;
        pintar();
    });

    function dinero(v) { return '$' + (Number(v) || 0).toFixed(2); }

    function pintar() {
        const tipo = val('type'), aplica = val('applies_to'), aud = val('audience');
        const v = parseFloat(valor.value) || 0;
        document.getElementById('bPre').textContent = tipo === 'porcentaje' ? '%' : 'US$';
        document.getElementById('bValorEt').textContent = tipo === 'porcentaje' ? 'Porcentaje de descuento'
            : tipo === 'monto' ? 'Monto a descontar (US$)'
            : (aplica === 'planes' ? 'Precio por mes del plan (US$)' : aplica === 'canciones' ? 'Precio de cada canción (US$)' : 'Precio por canción o por mes de plan (US$)');
        valor.max = tipo === 'porcentaje' ? 100 : 100000;

        document.getElementById('bClientes').style.display = aud === 'especificos' ? '' : 'none';

        document.getElementById('pCode').textContent = (code.value || 'CODIGO').toUpperCase().replace(/\s+/g, '');
        document.getElementById('pDesc').textContent = tipo === 'porcentaje' ? (v || 0) + '% de descuento'
            : tipo === 'monto' ? dinero(v) + ' de descuento'
            : 'Precio especial: ' + dinero(v) + (aplica === 'planes' ? ' por mes' : aplica === 'canciones' ? ' por canción' : ' por canción / por mes');
        const meta = [];
        meta.push(aplica === 'canciones' ? 'Válido en canciones' : aplica === 'planes' ? 'Válido en planes' : 'Válido en canciones y planes');
        meta.push(aud === 'publico' ? 'Para todo el público' : aud === 'clientes' ? 'Solo para clientes' : document.querySelectorAll('#bChips .bf-chip').length + ' cliente(s) elegido(s)');
        const min = parseFloat(f.min_amount.value);
        if (min > 0) meta.push('Compra mínima ' + dinero(min));
        if (f.expires_at.value) meta.push('Hasta el ' + f.expires_at.value.split('-').reverse().join('-'));
        document.getElementById('pMeta').innerHTML = meta.map(m => '<div>' + m + '</div>').join('');

        // Ejemplo con una compra de 3 canciones de $1.99
        const sub = 5.97;
        let d = tipo === 'porcentaje' ? sub * Math.min(100, v) / 100 : tipo === 'monto' ? v : Math.max(0, 1.99 - v) * 3;
        d = Math.max(0, Math.min(sub, d));
        document.getElementById('pEjemplo').textContent = aplica === 'planes'
            ? 'Se aplica en el pago del plan (según los meses que elija el cliente).'
            : 'Ejemplo: 3 canciones de $1.99 = $5.97 → pagaría ' + dinero(sub - d) + ' (descuento ' + dinero(d) + ').';
    }
    f.addEventListener('input', pintar);
    f.addEventListener('change', pintar);
    pintar();

    // Buscador de clientes
    const buscar = document.getElementById('bBuscar'), res = document.getElementById('bRes'), chips = document.getElementById('bChips');
    let t;
    buscar.addEventListener('input', () => {
        clearTimeout(t);
        const q = buscar.value.trim();
        if (q.length < 2) { res.style.display = 'none'; return; }
        t = setTimeout(async () => {
            const r = await fetch(@json(route('admin.coupons.clientes')) + '?q=' + encodeURIComponent(q), {headers: {Accept: 'application/json'}});
            const lista = await r.json();
            res.innerHTML = '';
            lista.forEach(u => {
                const d = document.createElement('div');
                d.innerHTML = '<strong></strong><small></small>';
                d.querySelector('strong').textContent = u.name;
                d.querySelector('small').textContent = u.email;
                d.addEventListener('click', () => { agregar(u); res.style.display = 'none'; buscar.value = ''; });
                res.appendChild(d);
            });
            if (!lista.length) res.innerHTML = '<div style="cursor:default;color:#8a8a8a;">Sin resultados</div>';
            res.style.display = 'block';
        }, 250);
    });
    document.addEventListener('click', e => { if (!e.target.closest('.bf-busca')) res.style.display = 'none'; });
    buscar.addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); });

    function agregar(u) {
        if (chips.querySelector('[data-id="' + u.id + '"]')) return;
        const s = document.createElement('span');
        s.className = 'bf-chip'; s.dataset.id = u.id;
        s.innerHTML = '<span></span> <small></small><input type="hidden" name="users[]"><button type="button" title="Quitar">×</button>';
        s.querySelector('span').textContent = u.name;
        s.querySelector('small').textContent = u.email;
        s.querySelector('input').value = u.id;
        chips.appendChild(s);
        pintar();
    }
    chips.addEventListener('click', e => { if (e.target.tagName === 'BUTTON') { e.target.closest('.bf-chip').remove(); pintar(); } });
})();
</script>
@endsection
