{{-- Tabla de tracks estilo Spotify. Requiere: $tracks (paginados) --}}
@php
    // Se calculan una sola vez por página, no por fila.
    $planActivo = auth()->user()?->currentPlan();
    // "Download" por plan solo mientras quede cupo este mes; sin cupo se
    // vuelve a mostrar el precio para comprar la canción suelta.
    $restantes = $planActivo ? (int) auth()->user()->downloadsRemaining() : 0;
    $descargaPorPlan = $planActivo && $restantes > 0;
    $compradas = auth()->check()
        ? auth()->user()->orders()->where('status', 'paid')
            ->join('order_items', 'order_items.order_id', '=', 'orders.id')
            ->pluck('order_items.track_id')->filter()->flip()
        : collect();
    $carrito = session('cart', []);
@endphp

@if ($planActivo)
    @once
        @php
            $vence = auth()->user()->plan_expires_at;
            $renueva = now()->addMonthNoOverflow()->startOfMonth();
        @endphp
        <div class="plan-aviso{{ $restantes > 0 ? '' : ' agotado' }}">
            <i class="fas {{ $restantes > 0 ? 'fa-crown' : 'fa-hourglass-half' }}"></i>
            <span>
                @if ($restantes > 0)
                    {{ __('messages.plan_banner', ['plan' => $planActivo->name, 'quedan' => number_format($restantes), 'total' => number_format($planActivo->downloads_per_month)]) }}
                    @if ($vence) {{ __('messages.plan_banner_vence', ['fecha' => $vence->format('d-m-Y')]) }} @endif
                @else
                    {{ __('messages.plan_banner_agotado', ['plan' => $planActivo->name, 'total' => number_format($planActivo->downloads_per_month), 'renueva' => $renueva->format('d-m-Y')]) }}
                @endif
            </span>
        </div>
        <style>
            .plan-aviso{display:flex;gap:12px;align-items:center;background:rgba(29,185,84,.1);border:1px solid rgba(29,185,84,.45);color:#d7f5e1;border-radius:12px;padding:12px 16px;margin:6px 0 16px;font-size:14px;line-height:1.5}
            .plan-aviso i{color:#1db954;font-size:18px}
            .plan-aviso.agotado{background:rgba(232,180,51,.1);border-color:rgba(232,180,51,.5);color:#f5e6c4}
            .plan-aviso.agotado i{color:#e8b433}
        </style>
    @endonce
@endif

<div class="tcab">
    <div></div>
    <div>{{ __('messages.title') }}</div>
    <div class="c-art">{{ __('messages.artist') }}</div>
    <div class="c-dj">{{ __('messages.dj') }}</div>
    <div class="c-bpm">{{ __('messages.bpm') }}</div>
    <div style="text-align:right;">{{ __('messages.price') }}</div>
</div>

@forelse ($tracks as $i => $track)
    @php
        $datosTrack = ['id' => $track->id, 'url' => $track->preview_url, 'titulo' => $track->title, 'artista' => $track->artist ?? $track->dj?->name];
    @endphp
    <div class="tfila" id="fila-{{ $track->id }}">
        @php
            $esVideo = 'video' === $track->type || Str::endsWith(Str::lower((string) $track->preview_url), '.mp4');
        @endphp
        <div style="text-align:center;">
            @if ($track->preview_url && $esVideo)
                <button type="button" class="tplay" onclick='playVideo(@json($datosTrack))' aria-label="Ver video">
                    <i class="fas fa-play"></i>
                </button>
            @elseif ($track->preview_url)
                <button type="button" class="tplay" onclick='playTrack(@json($datosTrack))' aria-label="Play">
                    <i class="fas fa-play"></i>
                </button>
            @else
                <span class="tplay" style="opacity:.4;cursor:default;"><i class="fas fa-headphones"></i></span>
            @endif
        </div>
        <div class="tnombre">{{ $track->title }}</div>
        <div class="tmeta c-art">{{ $track->artist ?? 'N/A' }}</div>
        <div class="tmeta c-dj">
            @if ($track->dj)
                <a href="{{ route('djs.show', $track->dj) }}">{{ $track->dj->name }}</a>
            @else
                {{ $track->genre?->name ?? 'N/A' }}
            @endif
        </div>
        <div class="tmeta c-bpm">{{ $track->bpm ?? 'N/A' }}</div>
        <div class="tprecio">
            @if (auth()->check() && ($compradas->has($track->id) || $descargaPorPlan))
                <a class="bcarrito" href="{{ route('download', $track) }}">
                    <i class="fas fa-download"></i> {{ __('messages.download') }}
                </a>
            @elseif (array_key_exists($track->id, $carrito))
                <a class="bcarrito" href="{{ route('cart.index') }}">{{ __('messages.go_to_cart') }}</a>
            @else
                <form method="POST" action="{{ route('cart.add', $track) }}" style="margin:0">
                    @csrf
                    <button type="submit" class="bprecio">
                        ${{ number_format((float) $track->price, 2) }} <i class="fas fa-shopping-cart"></i>
                    </button>
                </form>
            @endif
        </div>
    </div>
@empty
    <p style="color:#b3b3b3;padding:24px 12px;">{{ __('messages.no_results') }}</p>
@endforelse

<div class="pagin">
    {{ $tracks->onEachSide(1)->links('partials.pagination') }}
</div>
