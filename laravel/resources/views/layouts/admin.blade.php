<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Administración') — Prodeejay</title>
    <link rel="icon" type="image/png" href="{{ asset('img/icono.png') }}">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        body{padding-bottom:0;background:#0f0f0f}
        .adm{display:flex;min-height:100vh}
        .adm-side{width:225px;flex-shrink:0;background:#000;border-right:1px solid #1f1f1f;padding:22px 14px;display:flex;flex-direction:column;gap:4px;position:sticky;top:0;height:100vh;overflow-y:auto}
        .adm-side .logo{color:#1db954;font-weight:900;font-size:18px;letter-spacing:.5px;padding:0 10px 18px;display:flex;align-items:flex-end;gap:8px}
        .adm-side a{display:flex;align-items:center;gap:12px;color:#b3b3b3;font-size:14px;font-weight:600;padding:10px 12px;border-radius:8px;text-decoration:none}
        .adm-side a i{width:18px;text-align:center}
        .adm-side a:hover{color:#fff;background:#161616}
        .adm-side a.on{color:#000;background:#1db954}
        .adm-side .sep{border-top:1px solid #1f1f1f;margin:12px 0}
        .adm-side .abajo{margin-top:auto}
        .adm-main{flex:1;padding:28px 32px;min-width:0}
        .adm-top{display:flex;align-items:center;justify-content:space-between;margin-bottom:22px;gap:12px;flex-wrap:wrap}
        .adm-top h1{font-size:24px;font-weight:800;margin:0;color:#fff}
        .adm-top .quien{color:#b3b3b3;font-size:13px}
        .adm-cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:14px;margin-bottom:26px}
        .adm-card{background:#181818;border:1px solid #242424;border-radius:12px;padding:18px 20px}
        .adm-card .num{font-size:24px;font-weight:800;color:#fff}
        .adm-card .lbl{color:#b3b3b3;font-size:11px;text-transform:uppercase;letter-spacing:1px;margin-top:4px}
        .adm-card i{color:#1db954;margin-bottom:8px;font-size:18px}
        @media(max-width:800px){.adm{flex-direction:column}.adm-side{width:100%;height:auto;position:static;flex-direction:row;flex-wrap:wrap}.adm-side .abajo{margin-top:0}.adm-main{padding:18px}}
    </style>
</head>
<body>
<div class="adm">
    <aside class="adm-side">
        <div class="logo"><img src="{{ asset('img/logo-prodeejay.webp') }}" alt="Prodeejay Remix" style="height:46px;width:auto;display:block;"><span style="color:#666;font-size:11px;letter-spacing:1px;">ADMIN</span></div>
        @php
            $yo = auth()->user();
            $menuAdmin = [
                ['dashboard', 'admin.dashboard', 'admin.dashboard', 'fas fa-gauge', 'Dashboard'],
                ['reportes', 'admin.reports', 'admin.reports*', 'fas fa-chart-line', 'Reportes'],
                ['pedidos', 'admin.orders', 'admin.orders*', 'fas fa-receipt', 'Pedidos'],
                ['musica', 'admin.tracks', 'admin.tracks*', 'fas fa-music', 'Música'],
                ['djs', 'admin.djs', 'admin.djs*', 'fas fa-headphones', 'DJs'],
                ['suscripciones', 'admin.subs', 'admin.subs*', 'fas fa-id-card', 'Suscripciones'],
                ['playlists', 'admin.playlists', 'admin.playlists*', 'fas fa-list-ul', 'Playlists'],
                ['generos', 'admin.genres', 'admin.genres*', 'fas fa-tags', 'Géneros'],
                ['pagos', 'admin.payments', 'admin.payments*', 'fas fa-credit-card', 'Pagos'],
                ['bonos', 'admin.coupons', 'admin.coupons*', 'fas fa-ticket', 'Bonos'],
                ['impuestos', 'admin.taxes', 'admin.taxes*', 'fas fa-percent', 'Impuestos'],
                '-',
                ['paginas', 'admin.pages', 'admin.pages*', 'fas fa-file-lines', 'Páginas'],
                ['menu', 'admin.menu', 'admin.menu*', 'fas fa-bars', 'Menú'],
                ['seo', 'admin.seo', 'admin.seo*', 'fas fa-magnifying-glass-chart', 'SEO'],
                ['textos', 'admin.textos', 'admin.textos*', 'fas fa-language', 'Idiomas y textos'],
                ['sitio', 'admin.site', 'admin.site*', 'fas fa-gear', 'Sitio'],
                ['equipo', 'admin.users', 'admin.users*', 'fas fa-user-shield', 'Equipo y roles'],
            ];
            $hayAntes = false;
        @endphp
        @foreach ($menuAdmin as $m)
            @if ($m === '-')
                @if ($hayAntes)<div class="sep"></div>@endif
                @php $hayAntes = false; @endphp
            @elseif (\App\Support\Permisos::puedeVer($yo, $m[0]))
                @php $hayAntes = true; @endphp
                <a class="{{ request()->routeIs($m[2]) ? 'on' : '' }}" href="{{ route($m[1]) }}"><i class="{{ $m[3] }}"></i> {{ $m[4] }}@if (\App\Support\Permisos::nivel($yo, $m[0]) === 'ver')<i class="fas fa-eye" title="Solo lectura" style="margin-left:auto;color:#666;font-size:11px;"></i>@endif</a>
            @endif
        @endforeach
        <div class="abajo">
            <div class="sep"></div>
            <a class="{{ request()->routeIs('profile') ? 'on' : '' }}" href="{{ route('profile') }}"><i class="fas fa-user-gear"></i> Mi perfil</a>
            <a href="{{ route('home') }}"><i class="fas fa-arrow-up-right-from-square"></i> Ver el sitio</a>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <a href="#" onclick="this.closest('form').submit();return false;"><i class="fas fa-right-from-bracket"></i> Salir</a>
            </form>
        </div>
    </aside>

    @php
        $seccionActual = \App\Support\Permisos::seccionDeRuta((string) request()->route()?->getName());
        $soloLectura = $seccionActual && $seccionActual !== 'dashboard' && \App\Support\Permisos::nivel(auth()->user(), $seccionActual) === 'ver';
    @endphp
    <main class="adm-main{{ $soloLectura ? ' solo-lectura' : '' }}">
        <div class="adm-top">
            <h1>@yield('titulo_pagina', 'Administración')</h1>
            <span class="quien">{{ auth()->user()->name }} · {{ \App\Support\Permisos::ROLES[auth()->user()->rolEquipo()] ?? 'Equipo' }}</span>
        </div>

        @if ($soloLectura)
            <div class="aviso" style="background:#1d2633;border-color:#2f4a6b;color:#bcd3f0;"><i class="fas fa-eye"></i> Modo consulta: tu rol puede ver esta sección pero no modificarla.</div>
        @endif
        @if (session('status'))
            <div class="aviso">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="alerta">{{ $errors->first() }}</div>
        @endif

        @yield('content')
    </main>
    @if ($soloLectura)
        {{-- Modo consulta: sin botones para crear, editar o borrar; los formularios quedan de solo lectura. --}}
        <style>
            .solo-lectura form[method="POST"] button, .solo-lectura form[method="post"] button,
            .solo-lectura a[href*="/nuevo"], .solo-lectura a[href*="/nueva"], .solo-lectura a[href*="/editar"] { display:none !important; }
        </style>
        <script>
            document.querySelectorAll('.solo-lectura form[method="POST"], .solo-lectura form[method="post"]').forEach(function (f) {
                f.querySelectorAll('input, textarea, select').forEach(function (i) { if (i.type !== 'hidden') i.disabled = true; });
                f.addEventListener('submit', function (e) { e.preventDefault(); });
            });
        </script>
    @endif
</div>
</body>
</html>
