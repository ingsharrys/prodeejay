<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @php
        $seo = \App\Support\Seo::actual();
        $seoTitulo = $seo->titulo(html_entity_decode(trim($__env->yieldContent('title')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $seoDesc = $seo->descripcion(html_entity_decode(trim($__env->yieldContent('meta_description')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $seoKeywords = $seo->keywords(html_entity_decode(trim($__env->yieldContent('meta_keywords')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $seoImagen = $seo->imagen();
        $seoAjustes = \App\Support\Seo::ajustes();
        $ajustesSeo = \Illuminate\Support\Facades\Schema::hasTable('settings') ? [
            'ga'  => \App\Models\Setting::get('ga4_id'),
            'gsc' => \App\Models\Setting::get('gsc_verification'),
        ] : ['ga' => null, 'gsc' => null];
    @endphp
    <title>{{ $seoTitulo }}</title>
    <link rel="icon" type="image/png" href="{{ asset('img/icono.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('img/icono.png') }}">
    @if ($seoDesc !== '')
        <meta name="description" content="{{ $seoDesc }}">
    @endif
    @if ($seoKeywords !== '')
        <meta name="keywords" content="{{ $seoKeywords }}">
    @endif
    <meta name="robots" content="{{ $seo->robots() }}">
    @if (!empty($ajustesSeo['gsc']))
        <meta name="google-site-verification" content="{{ $ajustesSeo['gsc'] }}">
    @endif
    <link rel="canonical" href="{{ url()->current() }}">
    <meta property="og:site_name" content="{{ $seoAjustes['sitio'] }}">
    <meta property="og:title" content="{{ $seoTitulo }}">
    @if ($seoDesc !== '')
        <meta property="og:description" content="{{ $seoDesc }}">
    @endif
    <meta property="og:type" content="website">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:image" content="{{ $seoImagen }}">
    <meta property="og:locale" content="{{ $seo->ogLocale() }}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $seoTitulo }}">
    @if ($seoDesc !== '')
        <meta name="twitter:description" content="{{ $seoDesc }}">
    @endif
    <meta name="twitter:image" content="{{ $seoImagen }}">
    @if ($jsonLd = $seo->jsonLd())
        <script type="application/ld+json">{!! $jsonLd !!}</script>
    @endif
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    @stack('head')
    @if (!empty($ajustesSeo['ga']))
        <script async src="https://www.googletagmanager.com/gtag/js?id={{ $ajustesSeo['ga'] }}"></script>
        <script>
            window.dataLayer = window.dataLayer || [];
            function gtag(){ dataLayer.push(arguments); }
            gtag('js', new Date());
            gtag('config', @json($ajustesSeo['ga']));
        </script>
    @endif
</head>
<body>

@php
    $logoSitio = \Illuminate\Support\Facades\Schema::hasTable('settings') ? \App\Models\Setting::get('logo_url') : null;
    $menuCms = \Illuminate\Support\Facades\Schema::hasTable('menu_items')
        ? \App\Models\MenuItem::where('active', true)->orderBy('position')->get()
        : collect();
@endphp
<nav class="nav">
    <div class="nav-inner">
        {{-- Logo: el que se suba en Administración → Sitio, o el oficial (public/img/logo-prodeejay.webp). --}}
        <a class="logo" href="{{ route('home') }}" aria-label="{{ config('app.name', 'Prodeejay Remix') }}">
            <img src="{{ $logoSitio ?: asset('img/logo-prodeejay.webp') }}" alt="{{ config('app.name', 'Prodeejay Remix') }}" width="75" height="56">
        </a>
        @if ($menuCms->isNotEmpty())
            @foreach ($menuCms as $itemMenu)
                <a class="item {{ url()->current() === url($itemMenu->url) ? 'active' : '' }}" href="{{ url($itemMenu->url) }}">{{ $itemMenu->label() }}</a>
            @endforeach
        @else
            <a class="item {{ request()->routeIs('player') ? 'active' : '' }}" href="{{ route('player') }}">{{ __('messages.music') }}</a>
            <a class="item" href="{{ route('player.type', 'pack') }}">{{ __('messages.packs') }}</a>
            <a class="item" href="{{ route('player.type', 'video') }}">{{ __('messages.videos') }}</a>
            <a class="item {{ request()->routeIs('djs') ? 'active' : '' }}" href="{{ route('djs') }}">{{ __('messages.djs') }}</a>
            <a class="item {{ request()->routeIs('plans') ? 'active' : '' }}" href="{{ route('plans') }}">{{ __('messages.plans') }}</a>
        @endif
        <div class="spacer"></div>
        <span class="lang">
            <a href="{{ route('locale', 'es') }}" class="{{ app()->getLocale() === 'es' ? 'on' : '' }}">ES</a>
            <a href="{{ route('locale', 'en') }}" class="{{ app()->getLocale() === 'en' ? 'on' : '' }}">EN</a>
        </span>
        <a class="cart-btn" href="{{ route('cart.index') }}" title="{{ __('messages.cart') }}">
            <i class="fas fa-shopping-cart"></i>
            <span class="n">{{ count(session('cart', [])) }}</span>
        </a>
        @auth
            @if (auth()->user()->isAdmin())
                <a class="item" href="{{ route('admin.dashboard') }}">{{ __('messages.admin') }}</a>
            @elseif (auth()->user()->isDj())
                <a class="item" href="{{ route('dj.panel') }}">Mi panel DJ</a>
            @endif
            <a class="item" href="{{ route('account') }}">{{ __('messages.my_account') }}</a>
            <form method="POST" action="{{ route('logout') }}" style="display:inline">
                @csrf
                <button class="btn-sec btn-sm" type="submit">{{ __('messages.logout') }}</button>
            </form>
        @else
            <a class="item" href="{{ route('login') }}">{{ __('messages.login') }}</a>
            <a class="btn btn-sm" href="{{ route('register') }}">{{ __('messages.register') }}</a>
        @endauth
    </div>
</nav>

<main>
    @if (session('status'))
        <div class="container"><div class="aviso">{{ session('status') }}</div></div>
    @endif
    @if ($errors->any())
        <div class="container"><div class="alerta">{{ $errors->first() }}</div></div>
    @endif

    @yield('content')
</main>

@include('partials.player-bar')

@stack('scripts')
</body>
</html>
