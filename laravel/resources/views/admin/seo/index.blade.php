@extends('layouts.admin')

@section('title', 'SEO')
@section('titulo_pagina', 'SEO del sitio')

@php
    $icono = fn ($e) => $e === 'ok' ? 'fa-circle-check' : ($e === 'medio' ? 'fa-triangle-exclamation' : 'fa-circle-xmark');
    $colorProm = \App\Support\SeoAnalisis::color($promedio);
    $dominio = preg_replace('#^https?://#', '', rtrim(url('/'), '/'));
    $redes = [
        'instagram' => ['Instagram', 'fab fa-instagram', 'https://instagram.com/tu_cuenta'],
        'facebook' => ['Facebook (página)', 'fab fa-facebook', 'https://facebook.com/tu_pagina'],
        'youtube' => ['YouTube', 'fab fa-youtube', 'https://youtube.com/@tu_canal'],
        'tiktok' => ['TikTok', 'fab fa-tiktok', 'https://tiktok.com/@tu_cuenta'],
        'facebook_perfil' => ['Facebook (perfil personal)', 'fab fa-facebook', 'https://facebook.com/tu.perfil'],
        'whatsapp' => ['WhatsApp', 'fab fa-whatsapp', 'Número con indicativo, ej: +57 300 123 4567'],
    ];
@endphp

@section('content')
<style>
.seo-top{display:flex;gap:18px;align-items:center;background:#181818;border:1px solid #242424;border-radius:12px;padding:16px 20px;margin-bottom:16px;flex-wrap:wrap}
.seo-anillo{--p:0;--c:#1db954;width:74px;height:74px;border-radius:50%;background:conic-gradient(var(--c) calc(var(--p)*1%),#2a2a2a 0);display:grid;place-items:center;flex-shrink:0}
.seo-anillo span{width:58px;height:58px;border-radius:50%;background:#181818;display:grid;place-items:center;font-weight:800;font-size:18px}
.seo-top h2{margin:0 0 4px;font-size:17px}
.seo-top p{margin:0;color:#9a9a9a;font-size:13px;line-height:1.5}
.seo-tabs{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:16px;border-bottom:1px solid #242424}
.seo-tabs button{background:none;border:none;color:#b3b3b3;padding:10px 14px;font-size:14px;font-weight:700;cursor:pointer;border-bottom:2px solid transparent;margin-bottom:-1px}
.seo-tabs button.activa{color:#fff;border-bottom-color:#1db954}
.seo-tabs button i{margin-right:6px}
.seo-panel{display:none}.seo-panel.activa{display:block}
.seo-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:16px}
@media(max-width:1000px){.seo-grid{grid-template-columns:1fr}}
.seo-caja{background:#181818;border:1px solid #242424;border-radius:12px;padding:18px 20px;margin-bottom:16px}
.seo-caja h2{font-size:15px;margin:0 0 12px;color:#fff}
.seo-caja h2 i{color:#1db954;margin-right:6px}
.seo-caja h3{font-size:14px;margin:0;color:#fff}
.seo-caja label{color:#b3b3b3;font-size:12px;display:block;margin:10px 0 4px}
.seo-caja input[type=text],.seo-caja input[type=url],.seo-caja textarea{width:100%;background:#242424;border:1px solid #333;color:#fff;border-radius:8px;padding:9px 11px;font-size:13px;box-sizing:border-box;font-family:inherit}
.seo-caja textarea{min-height:64px;resize:vertical}
.seo-caja .ayuda{color:#8a8a8a;font-size:12px;margin:4px 0 0;line-height:1.5}
.seo-caja .ayuda a{color:#1db954}
.seo-caja code{background:#242424;padding:1px 5px;border-radius:4px;color:#1db954}
.dos{display:grid;grid-template-columns:1fr 1fr;gap:0 14px}
@media(max-width:800px){.dos{grid-template-columns:1fr}}
.cnt{float:right;font-weight:700}
.cnt.ok{color:#1db954}.cnt.medio{color:#e8b433}.cnt.mal{color:#e05252}
.chk{display:flex;gap:10px;align-items:flex-start;padding:7px 0;border-bottom:1px solid #202020;color:#ddd;font-size:13px;line-height:1.5}
.chk:last-child{border-bottom:none}
.chk i{margin-top:2px;flex-shrink:0}
.chk.ok i{color:#1db954}.chk.medio i{color:#e8b433}.chk.mal i{color:#e05252}
.seom{background:#242424;border-radius:99px;height:8px;width:90px;overflow:hidden;display:inline-block;vertical-align:middle}
.seom i{display:block;height:100%;border-radius:99px}
.seo-num{font-weight:800;font-size:14px}
.gprev{background:#fff;border-radius:10px;padding:14px 16px;margin:12px 0 4px;font-family:arial,sans-serif;max-width:620px}
.gprev .gp-url{color:#202124;font-size:12px;display:flex;align-items:center;gap:8px}
.gprev .gp-url img{width:22px;height:22px;border-radius:50%;background:#000}
.gprev .gp-tit{color:#1a0dab;font-size:19px;line-height:1.3;margin:5px 0 3px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.gprev .gp-desc{color:#4d5156;font-size:13px;line-height:1.55;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.gp-et{color:#8a8a8a;font-size:11px;text-transform:uppercase;letter-spacing:.06em;margin-top:12px}
.fila-ed{border:1px solid #242424;border-radius:10px;margin-bottom:10px;background:#151515}
.fila-ed>summary{list-style:none;cursor:pointer;display:flex;gap:14px;align-items:center;padding:12px 16px;flex-wrap:wrap}
.fila-ed>summary::-webkit-details-marker{display:none}
.fila-ed>summary .nom{flex:1;min-width:200px}
.fila-ed>summary .nom small{display:block;color:#8a8a8a;font-size:12px;margin-top:2px}
.fila-ed>summary .abrir{color:#1db954;font-size:12px;font-weight:700}
.fila-ed[open]>summary{border-bottom:1px solid #242424}
.fila-ed .cuerpo{padding:6px 16px 16px}
.etq{display:inline-block;font-size:11px;padding:2px 8px;border-radius:99px;background:#2a2a2a;color:#b3b3b3;margin-left:6px;font-weight:600}
.etq.plantilla{background:#1d3b2a;color:#7ee2a8}
.interruptor{display:flex;gap:10px;align-items:flex-start;color:#ddd;font-size:13px;margin-top:14px;cursor:pointer}
.interruptor input{width:auto;margin-top:3px}
.img-prev{width:100%;max-width:300px;aspect-ratio:1200/630;object-fit:cover;border-radius:8px;border:1px solid #333;background:#000;display:block;margin-top:8px}
.barra-guardar{display:flex;gap:10px;align-items:center;margin-top:14px;flex-wrap:wrap}
</style>

<div class="seo-top">
    <div class="seo-anillo" style="--p:{{ $promedio }};--c:{{ $colorProm }};"><span style="color:{{ $colorProm }};">{{ $promedio }}</span></div>
    <div style="flex:1;min-width:240px;">
        <h2>Puntaje SEO general: {{ $promedio }}/100</h2>
        <p>Promedio de {{ $paginas->count() }} página(s) del constructor y {{ count($secciones) }} secciones del sitio. Mejora los que estén en rojo o amarillo: título de 30–60 caracteres, descripción de 50–160 y la palabra clave principal en ambos.</p>
    </div>
</div>

<div class="seo-tabs" role="tablist">
    <button type="button" data-tab="general"><i class="fas fa-sliders"></i>General</button>
    <button type="button" data-tab="paginas"><i class="fas fa-file-lines"></i>Páginas</button>
    <button type="button" data-tab="secciones"><i class="fas fa-layer-group"></i>Secciones</button>
    <button type="button" data-tab="google"><i class="fab fa-google"></i>Google</button>
    <button type="button" data-tab="recomendaciones"><i class="fas fa-list-check"></i>Recomendaciones</button>
</div>

{{-- ===================== GENERAL ===================== --}}
<form class="seo-panel" id="panel-general" method="POST" action="{{ route('admin.seo.update') }}" enctype="multipart/form-data">
    @csrf @method('PUT')
    <input type="hidden" name="ga4_id" value="{{ $ga4 }}">
    <input type="hidden" name="gsc_verification" value="{{ $gsc }}">

    <div class="seo-grid">
        <div class="seo-caja" style="margin:0;">
            <h2><i class="fas fa-heading"></i> Nombre del sitio y formato de títulos</h2>
            <label>Nombre del sitio</label>
            <input type="text" name="seo_sitio_nombre" id="gSitio" maxlength="80" value="{{ old('seo_sitio_nombre', $ajustes['sitio']) }}">
            <label>Formato del título de cada página</label>
            <input type="text" name="seo_formato_titulo" id="gFormato" maxlength="80" value="{{ old('seo_formato_titulo', $ajustes['formato']) }}" placeholder="{titulo} — {sitio}">
            <p class="ayuda">Usa <code>{titulo}</code> (título de la página) y <code>{sitio}</code> (nombre del sitio). Ejemplos: <code>{titulo} — {sitio}</code> · <code>{titulo} | {sitio}</code>. Si un título ya incluye el nombre del sitio, no se repite.</p>
            <div class="gp-et">Así se verá, por ejemplo, la página de planes</div>
            <div class="gprev"><div class="gp-tit" id="gEjemplo"></div></div>

            <label class="interruptor">
                <input type="checkbox" name="seo_indexar" value="1" @checked(old('seo_indexar', $ajustes['indexar']))>
                <span><strong>Permitir que Google indexe el sitio.</strong><br><span style="color:#8a8a8a;font-size:12px;">Desactívalo solo mientras el sitio está en construcción: oculta todo el sitio de los buscadores (robots.txt y etiquetas noindex). El carrito, la cuenta, el pago y el administrador siempre quedan ocultos.</span></span>
            </label>
        </div>

        <div class="seo-caja" style="margin:0;">
            <h2><i class="fas fa-share-nodes"></i> Imagen al compartir</h2>
            <p class="ayuda" style="margin-top:0;">La imagen que aparece al compartir un enlace en WhatsApp, Facebook, Instagram o X cuando la página no tiene una propia. Tamaño ideal: <strong>1200×630</strong> px (JPG o PNG).</p>
            <img class="img-prev" src="{{ $ajustes['imagen'] ?: asset('img/compartir.jpg') }}" alt="Imagen al compartir">
            <label>Subir imagen</label>
            <input type="file" name="imagen" accept="image/jpeg,image/png,image/webp" style="color:#b3b3b3;font-size:13px;">
            <label>…o pegar la URL de la imagen</label>
            <input type="url" name="seo_og_image" maxlength="2000" value="{{ old('seo_og_image', $ajustes['imagen']) }}" placeholder="https://...">
            @if ($ajustes['imagen'])
                <label class="interruptor" style="margin-top:8px;"><input type="checkbox" name="quitar_imagen" value="1"> <span>Volver a la imagen por defecto (el logo)</span></label>
            @endif
        </div>
    </div>

    <div class="seo-caja">
        <h2><i class="fas fa-key"></i> Descripción y palabras clave por defecto</h2>
        <p class="ayuda" style="margin-top:0;">Se usan en todo lo que no tenga las suyas propias (páginas, secciones, DJs…).</p>
        <div class="dos">
            <div>
                <label>Meta descripción (español) <span class="cnt" data-cnt="gDescEs" data-min="50" data-max="160"></span></label>
                <textarea name="seo_desc_es" id="gDescEs" maxlength="300" placeholder="Remixes, packs y sets exclusivos para DJs…">{{ old('seo_desc_es', $ajustes['desc_es']) }}</textarea>
            </div>
            <div>
                <label>Meta description (English) <span class="cnt" data-cnt="gDescEn" data-min="50" data-max="160"></span></label>
                <textarea name="seo_desc_en" id="gDescEn" maxlength="300">{{ old('seo_desc_en', $ajustes['desc_en']) }}</textarea>
            </div>
            <div>
                <label>Palabras clave (español)</label>
                <input type="text" name="seo_keywords_es" maxlength="500" value="{{ old('seo_keywords_es', $ajustes['keywords_es']) }}" placeholder="remixes para dj, packs para dj, música para dj, guaracha">
            </div>
            <div>
                <label>Keywords (English)</label>
                <input type="text" name="seo_keywords_en" maxlength="500" value="{{ old('seo_keywords_en', $ajustes['keywords_en']) }}" placeholder="dj remixes, dj packs, music for djs">
            </div>
        </div>
        <p class="ayuda">Separa las palabras clave con comas. Consejo: Google ya casi no usa la etiqueta "keywords"; lo que realmente posiciona es que la palabra clave aparezca en el <strong>título</strong>, la <strong>descripción</strong> y el <strong>contenido</strong>. Por eso el medidor revisa dónde aparece la primera palabra clave de cada página.</p>
    </div>

    <div class="seo-caja">
        <h2><i class="fas fa-hashtag"></i> Redes sociales</h2>
        <p class="ayuda" style="margin-top:0;">Google las enlaza a tu marca (datos estructurados de la organización en la portada).</p>
        <div class="dos">
            @foreach ($redes as $clave => [$nombre, $ico, $ej])
                <div>
                    <label><i class="{{ $ico }}"></i> {{ $nombre }}</label>
                    <input type="{{ $clave === 'whatsapp' ? 'text' : 'url' }}" name="social[{{ $clave }}]" maxlength="300" value="{{ old('social.' . $clave, $ajustes['social'][$clave] ?? '') }}" placeholder="{{ $ej }}">
                </div>
            @endforeach
        </div>
    </div>

    <button class="btn" type="submit"><i class="fas fa-floppy-disk"></i> Guardar ajustes generales</button>
</form>

{{-- ===================== PÁGINAS ===================== --}}
<div class="seo-panel" id="panel-paginas">
    <div class="seo-caja">
        <h2><i class="fas fa-file-lines"></i> SEO de las páginas del constructor</h2>
        <p class="ayuda" style="margin:-4px 0 14px;">Haz clic en una página para editar su título, descripción y palabras clave aquí mismo, con la vista previa de cómo se verá en Google. El contenido se edita en Administración → Páginas.</p>

        @forelse ($paginas as $fila)
            @php
                $p = $fila['page'];
                $puntos = $fila['seo']['puntos'];
                $color = \App\Support\SeoAnalisis::color($puntos);
            @endphp
            <details class="fila-ed" id="pag-{{ $p->id }}">
                <summary>
                    <div class="nom">
                        <strong>{{ $p->title_es }}</strong>
                        @unless ($p->active)<span class="etq">borrador</span>@endunless
                        @if ($p->noindex)<span class="etq">oculta a Google</span>@endif
                        <small>/{{ $p->slug }}</small>
                    </div>
                    <span class="seo-num" style="color:{{ $color }};">{{ $puntos }}/100</span>
                    <span class="seom"><i style="width:{{ $puntos }}%;background:{{ $color }};"></i></span>
                    <span class="abrir"><i class="fas fa-pen"></i> Editar SEO</span>
                </summary>
                <form class="cuerpo seo-ed" method="POST" action="{{ route('admin.seo.pagina', $p) }}"
                      data-auto-titulo="{{ $p->title_es }}" data-auto-desc="{{ $ajustes['desc_es'] }}" data-url="{{ $dominio }} › {{ $p->slug }}">
                    @csrf @method('PUT')
                    <div class="dos">
                        <div>
                            <label>Título SEO (español) <span class="cnt" data-min="30" data-max="60"></span></label>
                            <input type="text" name="seo_title_es" data-campo="titulo" maxlength="190" value="{{ $p->seo_title_es }}" placeholder="{{ $p->title_es }}">
                        </div>
                        <div>
                            <label>SEO title (English) <span class="cnt" data-min="30" data-max="60"></span></label>
                            <input type="text" name="seo_title_en" maxlength="190" value="{{ $p->seo_title_en }}" placeholder="{{ $p->title_en }}">
                        </div>
                        <div>
                            <label>Meta descripción (español) <span class="cnt" data-min="50" data-max="160"></span></label>
                            <textarea name="seo_description_es" data-campo="desc" maxlength="300" placeholder="Lo que Google muestra bajo el título (50–160 caracteres)">{{ $p->seo_description_es }}</textarea>
                        </div>
                        <div>
                            <label>Meta description (English) <span class="cnt" data-min="50" data-max="160"></span></label>
                            <textarea name="seo_description_en" maxlength="300">{{ $p->seo_description_en }}</textarea>
                        </div>
                        <div>
                            <label>Palabras clave (español) · la primera es la principal</label>
                            <input type="text" name="seo_keywords_es" maxlength="255" value="{{ $p->seo_keywords_es }}" placeholder="música para djs, remixes, packs">
                        </div>
                        <div>
                            <label>Keywords (English) · the first one is the main keyword</label>
                            <input type="text" name="seo_keywords_en" maxlength="255" value="{{ $p->seo_keywords_en }}">
                        </div>
                        <div>
                            <label>Imagen al compartir (URL, opcional)</label>
                            <input type="text" name="og_image" maxlength="500" value="{{ $p->og_image }}" placeholder="Por defecto: la imagen general del sitio">
                        </div>
                        <div>
                            <label class="interruptor" style="margin-top:30px;">
                                <input type="checkbox" name="noindex" value="1" @checked($p->noindex)>
                                <span>Ocultar de Google (noindex) — solo para páginas privadas</span>
                            </label>
                        </div>
                    </div>
                    <div class="gp-et">Vista previa en Google</div>
                    <div class="gprev">
                        <div class="gp-url"><img src="{{ asset('img/icono.png') }}" alt=""> <span>{{ $dominio }} › {{ $p->slug }}</span></div>
                        <div class="gp-tit"></div>
                        <div class="gp-desc"></div>
                    </div>
                    <div style="margin-top:10px;">
                        @foreach ($fila['seo']['checks'] as $c)
                            <div class="chk {{ $c['estado'] }}"><i class="fas {{ $icono($c['estado']) }}"></i><span>{{ $c['texto'] }}</span></div>
                        @endforeach
                    </div>
                    <div class="barra-guardar">
                        <button class="btn" type="submit"><i class="fas fa-floppy-disk"></i> Guardar SEO de la página</button>
                        <a class="btn-sec btn-sm" href="{{ route('admin.pages.edit', $p) }}"><i class="fas fa-pen-ruler"></i> Editar contenido</a>
                        @if ($p->active)
                            <a class="btn-sec btn-sm" href="{{ url('/' . $p->slug) }}" target="_blank"><i class="fas fa-up-right-from-square"></i> Ver página</a>
                        @endif
                    </div>
                </form>
            </details>
        @empty
            <p style="color:#b3b3b3;">Aún no hay páginas. Crea las páginas por defecto en Administración → Páginas.</p>
        @endforelse
    </div>
</div>

{{-- ===================== SECCIONES ===================== --}}
<form class="seo-panel" id="panel-secciones" method="POST" action="{{ route('admin.seo.secciones') }}">
    @csrf @method('PUT')
    <div class="seo-caja">
        <h2><i class="fas fa-layer-group"></i> SEO de las secciones del sitio</h2>
        <p class="ayuda" style="margin:-4px 0 14px;">Personaliza el título, la descripción y las palabras clave de la portada, la música, los DJs, los planes y las playlists. Si dejas un campo vacío se usa el valor automático (el que ves en gris). En las plantillas de DJ y playlist usa <code>{nombre}</code> y se reemplaza por el nombre de cada uno, p. ej. <code>{nombre} — Remixes y packs exclusivos</code>.</p>

        @foreach ($secciones as $clave => $s)
            @php
                $g = $s['guardado'];
                $color = \App\Support\SeoAnalisis::color($s['seo']['puntos']);
                $plantilla = !empty($s['plantilla']);
                $ejemplo = $s['auto']['ejemplo'] ?? [];
            @endphp
            <details class="fila-ed" id="sec-{{ $clave }}">
                <summary>
                    <div class="nom">
                        <strong>{{ $s['nombre'] }}</strong>
                        @if ($plantilla)<span class="etq plantilla">plantilla · {nombre}</span>@endif
                        <small>{{ $s['ruta'] }} · {{ $s['titulo'] }}</small>
                        @if (!empty($s['auto']['portada']))
                            <small>Esta sección muestra la página «{{ $s['auto']['portada']->title_es }}» del constructor: si dejas esto vacío se usa el SEO de esa página.</small>
                        @endif
                    </div>
                    <span class="seo-num" style="color:{{ $color }};">{{ $s['seo']['puntos'] }}/100</span>
                    <span class="seom"><i style="width:{{ $s['seo']['puntos'] }}%;background:{{ $color }};"></i></span>
                    <span class="abrir"><i class="fas fa-pen"></i> Editar SEO</span>
                </summary>
                <div class="cuerpo seo-ed" data-auto-titulo="{{ $s['auto']['titulo'] ?? '' }}" data-auto-desc="{{ ($s['auto']['desc'] ?? '') ?: $ajustes['desc_es'] }}"
                     data-ejemplo='@json($ejemplo)'>
                    <div class="dos">
                        <div>
                            <label>Título (español) <span class="cnt" data-min="30" data-max="60"></span></label>
                            <input type="text" name="sec[{{ $clave }}][titulo_es]" data-campo="titulo" maxlength="190" value="{{ $g['titulo_es'] ?? '' }}" placeholder="{{ $s['auto']['titulo'] ?? '' }}">
                        </div>
                        <div>
                            <label>Title (English) <span class="cnt" data-min="30" data-max="60"></span></label>
                            <input type="text" name="sec[{{ $clave }}][titulo_en]" maxlength="190" value="{{ $g['titulo_en'] ?? '' }}" placeholder="Automático (texto en inglés del sitio)">
                        </div>
                        <div>
                            <label>Meta descripción (español) <span class="cnt" data-min="50" data-max="160"></span></label>
                            <textarea name="sec[{{ $clave }}][desc_es]" data-campo="desc" maxlength="300" placeholder="{{ $plantilla ? 'Por defecto: la biografía o descripción de cada uno' : (($s['auto']['desc'] ?? '') ?: 'Por defecto: la descripción general del sitio') }}">{{ $g['desc_es'] ?? '' }}</textarea>
                        </div>
                        <div>
                            <label>Meta description (English) <span class="cnt" data-min="50" data-max="160"></span></label>
                            <textarea name="sec[{{ $clave }}][desc_en]" maxlength="300">{{ $g['desc_en'] ?? '' }}</textarea>
                        </div>
                        <div>
                            <label>Palabras clave (español) · la primera es la principal</label>
                            <input type="text" name="sec[{{ $clave }}][keywords_es]" maxlength="300" value="{{ $g['keywords_es'] ?? '' }}" placeholder="Por defecto: las palabras clave generales">
                        </div>
                        <div>
                            <label>Keywords (English)</label>
                            <input type="text" name="sec[{{ $clave }}][keywords_en]" maxlength="300" value="{{ $g['keywords_en'] ?? '' }}">
                        </div>
                    </div>
                    <div class="gp-et">Vista previa en Google{{ $plantilla ? ' (con ' . ($ejemplo['{nombre}'] ?? '') . ' de ejemplo)' : '' }}</div>
                    <div class="gprev">
                        <div class="gp-url"><img src="{{ asset('img/icono.png') }}" alt=""> <span>{{ $dominio }}{{ $s['ruta'] === '/' ? '' : ' › ' . trim(str_replace('/', ' › ', $s['ruta']), ' ›') }}</span></div>
                        <div class="gp-tit"></div>
                        <div class="gp-desc"></div>
                    </div>
                    <div style="margin-top:10px;">
                        @foreach ($s['seo']['checks'] as $c)
                            <div class="chk {{ $c['estado'] }}"><i class="fas {{ $icono($c['estado']) }}"></i><span>{{ $c['texto'] }}</span></div>
                        @endforeach
                    </div>
                </div>
            </details>
        @endforeach
        <div class="barra-guardar"><button class="btn" type="submit"><i class="fas fa-floppy-disk"></i> Guardar SEO de las secciones</button></div>
    </div>
</form>

{{-- ===================== GOOGLE ===================== --}}
<form class="seo-panel" id="panel-google" method="POST" action="{{ route('admin.seo.update') }}">
    @csrf @method('PUT')
    {{-- Conserva los ajustes generales al guardar esta pestaña --}}
    <input type="hidden" name="seo_sitio_nombre" value="{{ $ajustes['sitio'] }}">
    <input type="hidden" name="seo_formato_titulo" value="{{ $ajustes['formato'] }}">
    <input type="hidden" name="seo_desc_es" value="{{ $ajustes['desc_es'] }}">
    <input type="hidden" name="seo_desc_en" value="{{ $ajustes['desc_en'] }}">
    <input type="hidden" name="seo_keywords_es" value="{{ $ajustes['keywords_es'] }}">
    <input type="hidden" name="seo_keywords_en" value="{{ $ajustes['keywords_en'] }}">
    <input type="hidden" name="seo_og_image" value="{{ $ajustes['imagen'] }}">
    @if ($ajustes['indexar'])<input type="hidden" name="seo_indexar" value="1">@endif
    @foreach ($ajustes['social'] as $red => $url)
        <input type="hidden" name="social[{{ $red }}]" value="{{ $url }}">
    @endforeach

    <div class="seo-caja">
        <h2><i class="fab fa-google"></i> Conexión con Google</h2>
        <label>Google Analytics 4 · ID de medición</label>
        <input type="text" name="ga4_id" value="{{ old('ga4_id', $ga4) }}" placeholder="G-XXXXXXXXXX">
        <p class="ayuda">Crea una propiedad en <a href="https://analytics.google.com" target="_blank">analytics.google.com</a> → Administrar → Flujos de datos → Web, y pega aquí el <strong>ID de medición</strong> (empieza por G-). También puedes pegar el fragmento completo y yo extraigo el ID. El código de medición se añade solo a todas las páginas.</p>

        <label>Google Search Console · código de verificación</label>
        <input type="text" name="gsc_verification" value="{{ old('gsc_verification', $gsc) }}" placeholder='código o etiqueta &lt;meta name="google-site-verification" ...&gt;'>
        <p class="ayuda">En <a href="https://search.google.com/search-console" target="_blank">search.google.com/search-console</a> añade tu propiedad (prefijo de URL), elige el método <strong>Etiqueta HTML</strong> y pega aquí la etiqueta o solo el código. Luego vuelve a Search Console y pulsa "Verificar". Después envía el sitemap: <strong>{{ url('/sitemap.xml') }}</strong></p>

        <button class="btn" type="submit" style="margin-top:14px;"><i class="fas fa-floppy-disk"></i> Guardar conexión</button>
    </div>
</form>

{{-- ===================== RECOMENDACIONES ===================== --}}
<div class="seo-panel" id="panel-recomendaciones">
    <div class="seo-caja">
        <h2><i class="fas fa-list-check"></i> Recomendaciones del sitio</h2>
        @foreach ($sitio as [$estado, $texto])
            <div class="chk {{ $estado }}"><i class="fas {{ $icono($estado) }}"></i><span>{{ $texto }}</span></div>
        @endforeach
        <div class="chk ok"><i class="fas fa-sitemap"></i>
            <span>Archivos para buscadores: <a href="{{ route('sitemap') }}" target="_blank" style="color:#1db954;">/sitemap.xml</a> · <a href="{{ route('robots') }}" target="_blank" style="color:#1db954;">/robots.txt</a></span>
        </div>
    </div>
    <div class="seo-caja">
        <h2><i class="fas fa-lightbulb"></i> Cómo optimizar cada página</h2>
        <div class="chk ok"><i class="fas fa-1"></i><span>Elige <strong>una palabra clave principal</strong> por página: la búsqueda exacta por la que quieres aparecer (p. ej. "packs de guaracha para dj"). No repitas la misma en varias páginas.</span></div>
        <div class="chk ok"><i class="fas fa-2"></i><span>Ponla al <strong>inicio del título</strong> (30–60 caracteres) y úsala de forma natural en la <strong>descripción</strong> (50–160 caracteres), que debe invitar a hacer clic.</span></div>
        <div class="chk ok"><i class="fas fa-3"></i><span>Inclúyela en el <strong>encabezado y el texto</strong> de la página, y en la URL cuando sea posible.</span></div>
        <div class="chk ok"><i class="fas fa-4"></i><span>Completa la versión en <strong>inglés</strong> para posicionar también en búsquedas en inglés.</span></div>
        <div class="chk ok"><i class="fas fa-5"></i><span>Revisa en Search Console → Rendimiento qué búsquedas te traen visitas y ajusta los títulos de las páginas con muchas impresiones y pocos clics.</span></div>
    </div>
</div>

<script>
(function () {
    // Pestañas (recordadas en la URL: #general, #paginas, #pag-3, #sec-djs…)
    const tabs = document.querySelectorAll('.seo-tabs button');
    function mostrar(id) {
        tabs.forEach(b => b.classList.toggle('activa', b.dataset.tab === id));
        document.querySelectorAll('.seo-panel').forEach(p => p.classList.toggle('activa', p.id === 'panel-' + id));
    }
    tabs.forEach(b => b.addEventListener('click', () => { mostrar(b.dataset.tab); history.replaceState(null, '', '#' + b.dataset.tab); }));
    const h = location.hash.slice(1);
    const destino = h && document.getElementById(h);
    if (destino && destino.classList.contains('fila-ed')) {
        mostrar(h.startsWith('sec-') ? 'secciones' : 'paginas');
        destino.open = true;
        setTimeout(() => destino.scrollIntoView({block: 'start'}), 50);
    } else {
        mostrar(document.getElementById('panel-' + h) ? h : 'general');
    }

    // Formato de títulos
    const sitio = document.getElementById('gSitio');
    const formato = document.getElementById('gFormato');
    function formatear(t) {
        const s = (sitio.value.trim() || @json($ajustes['sitio']));
        const f = (formato.value.trim() || '{titulo} — {sitio}');
        t = t.trim();
        if (!t) return s;
        if (t.toLowerCase().includes(s.toLowerCase())) return t;
        return f.replace('{titulo}', t).replace('{sitio}', s);
    }
    function ejemploGeneral() { document.getElementById('gEjemplo').textContent = formatear(@json(__('messages.membership_plans', [], 'es'))); }
    [sitio, formato].forEach(i => i.addEventListener('input', () => { ejemploGeneral(); document.querySelectorAll('.seo-ed').forEach(previa); }));
    ejemploGeneral();

    // Contadores de caracteres
    function contar(campo) {
        const cnt = campo.closest('div').querySelector('.cnt');
        if (!cnt) return;
        const n = campo.value.trim().length;
        const min = +cnt.dataset.min, max = +cnt.dataset.max;
        if (n === 0 && campo.closest('.seo-ed')) { cnt.textContent = 'automático'; cnt.className = 'cnt'; return; }
        cnt.textContent = n + '/' + max;
        cnt.className = 'cnt ' + (n === 0 ? 'mal' : (n >= min && n <= max ? 'ok' : 'medio'));
    }
    document.querySelectorAll('.cnt').forEach(c => {
        const campo = c.dataset.cnt ? document.getElementById(c.dataset.cnt) : c.closest('div').querySelector('input,textarea');
        if (!campo) return;
        campo.addEventListener('input', () => contar(campo));
        contar(campo);
    });

    // Vista previa de Google
    function previa(ed) {
        const ej = ed.dataset.ejemplo ? JSON.parse(ed.dataset.ejemplo) : {};
        const susti = t => Object.keys(ej).reduce((acc, k) => acc.split(k).join(ej[k]), t);
        const tit = ed.querySelector('[data-campo=titulo]');
        const desc = ed.querySelector('[data-campo=desc]');
        const t = susti((tit && tit.value.trim()) || ed.dataset.autoTitulo || '');
        let d = susti((desc && desc.value.trim()) || ed.dataset.autoDesc || '');
        if (d.length > 160) d = d.slice(0, 157) + '…';
        ed.querySelector('.gp-tit').textContent = formatear(t);
        ed.querySelector('.gp-desc').textContent = d || 'Sin descripción: Google mostrará un fragmento cualquiera de la página.';
    }
    document.querySelectorAll('.seo-ed').forEach(ed => {
        ed.querySelectorAll('[data-campo]').forEach(i => i.addEventListener('input', () => previa(ed)));
        previa(ed);
    });
})();
</script>
@endsection
