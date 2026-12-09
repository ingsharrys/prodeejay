{{-- Explorador de /music: navegar carpetas, crear, subir por trozos y elegir archivo. --}}
<style>
    .mx-campo { display:flex; gap:8px; align-items:stretch; }
    .mx-campo input { flex:1; min-width:0; }
    .mx-abrir { white-space:nowrap; background:#2a2a2a; color:#fff; border:1px solid #3a3a3a; border-radius:8px; padding:0 14px; font-size:13px; cursor:pointer; }
    .mx-abrir:hover { border-color:#1db954; color:#1db954; }
    .mx-velo { position:fixed; inset:0; background:rgba(0,0,0,.7); display:none; align-items:center; justify-content:center; z-index:1000; padding:16px; }
    .mx-velo.on { display:flex; }
    .mx-caja { background:#181818; border:1px solid #2a2a2a; border-radius:14px; width:100%; max-width:760px; max-height:88vh; display:flex; flex-direction:column; overflow:hidden; }
    .mx-cab { display:flex; align-items:center; justify-content:space-between; padding:16px 20px; border-bottom:1px solid #2a2a2a; }
    .mx-cab h3 { margin:0; font-size:16px; color:#fff; }
    .mx-cerrar { background:none; border:0; color:#b3b3b3; font-size:20px; cursor:pointer; }
    .mx-migas { padding:12px 20px 0; font-size:13px; color:#b3b3b3; display:flex; flex-wrap:wrap; gap:4px; align-items:center; }
    .mx-migas a { color:#1db954; cursor:pointer; text-decoration:none; }
    .mx-barra { display:flex; flex-wrap:wrap; gap:8px; padding:12px 20px; border-bottom:1px solid #2a2a2a; }
    .mx-barra input[type=text], .mx-barra input[type=search] { background:#242424; border:1px solid #333; color:#fff; border-radius:8px; padding:9px 12px; font-size:13px; outline:none; }
    .mx-barra input:focus { border-color:#1db954; }
    .mx-btn { background:#2a2a2a; color:#fff; border:1px solid #3a3a3a; border-radius:8px; padding:9px 12px; font-size:13px; cursor:pointer; white-space:nowrap; }
    .mx-btn:hover { border-color:#1db954; }
    .mx-btn.verde { background:#1db954; color:#000; border-color:#1db954; font-weight:600; }
    .mx-btn:disabled { opacity:.5; cursor:not-allowed; }
    .mx-lista { overflow:auto; flex:1; padding:6px 10px 12px; min-height:180px; }
    .mx-item { display:flex; align-items:center; gap:10px; padding:9px 10px; border-radius:8px; font-size:13px; color:#ddd; }
    .mx-item:hover { background:#242424; }
    .mx-item .n { flex:1; min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
    .mx-item .m { color:#777; font-size:12px; white-space:nowrap; }
    .mx-item.carpeta { cursor:pointer; }
    .mx-item.carpeta i { color:#e5b13a; }
    .mx-item.archivo i { color:#1db954; }
    .mx-item.actual { outline:1px solid #1db954; }
    .mx-vacio { color:#777; font-size:13px; padding:24px; text-align:center; }
    .mx-cola { padding:0 20px; }
    .mx-subida { background:#242424; border-radius:8px; padding:10px 12px; margin:10px 0 0; font-size:13px; color:#ddd; }
    .mx-subida .barra { height:6px; background:#333; border-radius:3px; margin-top:8px; overflow:hidden; }
    .mx-subida .barra span { display:block; height:100%; width:0; background:#1db954; transition:width .2s; }
    .mx-subida.mal { color:#ff6b7a; }
    .mx-aviso { padding:8px 20px 0; font-size:12px; color:#ff6b7a; min-height:0; }
    .mx-pie { padding:10px 20px 14px; color:#777; font-size:12px; border-top:1px solid #2a2a2a; }
</style>

<div class="mx-velo" id="mx-velo" aria-hidden="true">
    <div class="mx-caja" role="dialog" aria-modal="true" aria-labelledby="mx-titulo">
        <div class="mx-cab">
            <h3 id="mx-titulo"><i class="fas fa-folder-open" style="color:#1db954;"></i> <span id="mx-titulo-texto">Carpeta de música</span></h3>
            <button type="button" class="mx-cerrar" id="mx-cerrar" aria-label="Cerrar">&times;</button>
        </div>
        <div class="mx-migas" id="mx-migas"></div>
        <div class="mx-aviso" id="mx-aviso"></div>
        <div class="mx-barra">
            <input type="text" id="mx-nueva" placeholder="Nueva carpeta (ej. DJ Wasson)" maxlength="60" style="flex:1;min-width:160px;">
            <button type="button" class="mx-btn" id="mx-crear"><i class="fas fa-folder-plus"></i> Crear carpeta aquí</button>
            <button type="button" class="mx-btn verde" id="mx-subir"><i class="fas fa-upload"></i> Subir archivo aquí</button>
            <input type="file" id="mx-archivo" hidden accept=".{{ implode(',.', config('musica.tipos')) }}">
            <input type="search" id="mx-buscar" placeholder="Buscar en esta carpeta…" style="flex-basis:100%;">
            <label style="display:flex;align-items:center;gap:6px;font-size:12px;color:#b3b3b3;">
                <input type="checkbox" id="mx-reemplazar" style="width:auto;"> Reemplazar si ya existe uno con el mismo nombre
            </label>
        </div>
        <div class="mx-cola" id="mx-cola"></div>
        <div class="mx-lista" id="mx-lista"><div class="mx-vacio">Cargando…</div></div>
        <div class="mx-pie">
            Haz clic en una carpeta para entrar y en <strong>Usar</strong> para elegir el archivo.
            Formatos: {{ strtoupper(implode(' · ', config('musica.tipos'))) }} · sin límite de tamaño del hosting (se sube por partes).
        </div>
    </div>
</div>

<script>
(function () {
    'use strict';
    const C = {
        listar: @json(route('admin.musica.listar')),
        crear: @json(route('admin.musica.carpeta')),
        subir: @json(route('admin.musica.subir')),
        csrf: @json(csrf_token()),
        urlRaiz: @json(config('musica.url')),
        trozo: {{ \App\Support\Musica::tamanoTrozo() }},
        maximo: {{ (int) config('musica.maximo') }},
        tipos: @json(config('musica.tipos')),
    };
    const $ = (id) => document.getElementById(id);
    const velo = $('mx-velo'), lista = $('mx-lista'), migas = $('mx-migas'), aviso = $('mx-aviso');
    const cola = $('mx-cola'), buscar = $('mx-buscar'), inputArchivo = $('mx-archivo');
    let carpeta = '', destino = null, datos = { carpetas: [], archivos: [] }, subiendo = false;

    const tamano = (b) => { const u = ['B', 'KB', 'MB', 'GB']; let i = 0; while (b >= 1024 && i < 3) { b /= 1024; i++; } return b.toFixed(i ? 1 : 0) + ' ' + u[i]; };
    const fecha = (t) => new Date(t * 1000).toLocaleDateString();
    const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const decir = (m) => { aviso.textContent = m || ''; };

    async function pedir(url, opciones) {
        const r = await fetch(url, Object.assign({ credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': C.csrf, 'Accept': 'application/json' } }, opciones || {}));
        let j = null;
        try { j = await r.json(); } catch (e) { throw new Error(r.status === 419 ? 'La sesión expiró. Recarga la página.' : 'Respuesta inesperada del servidor (' + r.status + ').'); }
        if (!r.ok) throw new Error((j && (j.mensaje || j.message)) || 'Error ' + r.status);
        return j;
    }

    /* Carpeta donde está el archivo que ya tiene el campo (si es de /music). */
    function carpetaDe(url) {
        if (!url || url.indexOf(C.urlRaiz + '/') !== 0) return null;
        const partes = url.slice(C.urlRaiz.length + 1).split('/').map(decodeURIComponent);
        partes.pop();
        return partes.join('/');
    }

    async function abrirCarpeta(rel) {
        decir('');
        lista.innerHTML = '<div class="mx-vacio">Cargando…</div>';
        try {
            datos = await pedir(C.listar + '?carpeta=' + encodeURIComponent(rel));
            carpeta = datos.carpeta;
            try { localStorage.setItem('mx-carpeta', carpeta); } catch (e) {}
        } catch (e) {
            if (rel !== '') return abrirCarpeta('');
            lista.innerHTML = '<div class="mx-vacio">' + esc(e.message) + '</div>';
            return;
        }
        $('mx-crear').disabled = !datos.puede_crear;
        $('mx-nueva').disabled = !datos.puede_crear;
        $('mx-nueva').placeholder = datos.puede_crear ? 'Nueva carpeta (ej. DJ Wasson)' : 'Límite de niveles de carpetas alcanzado';
        pintarMigas();
        pintar();
    }

    function pintarMigas() {
        const partes = carpeta ? carpeta.split('/') : [];
        let html = '<a data-ir="">/music</a>', acum = '';
        partes.forEach((p) => { acum += (acum ? '/' : '') + p; html += ' <span>›</span> <a data-ir="' + esc(acum) + '">' + esc(p) + '</a>'; });
        migas.innerHTML = html;
    }

    function pintar() {
        const q = buscar.value.trim().toLowerCase();
        const actual = destino ? destino.value : '';
        const carpetas = datos.carpetas.filter((c) => !q || c.toLowerCase().includes(q));
        const archivos = datos.archivos.filter((a) => !q || a.nombre.toLowerCase().includes(q));
        let html = '';
        if (carpeta) html += '<div class="mx-item carpeta" data-ir="' + esc(carpeta.split('/').slice(0, -1).join('/')) + '"><i class="fas fa-turn-up"></i><span class="n">.. (subir un nivel)</span></div>';
        carpetas.forEach((c) => {
            html += '<div class="mx-item carpeta" data-ir="' + esc((carpeta ? carpeta + '/' : '') + c) + '"><i class="fas fa-folder"></i><span class="n">' + esc(c) + '</span><i class="fas fa-chevron-right" style="color:#555;"></i></div>';
        });
        archivos.slice(0, 500).forEach((a) => {
            html += '<div class="mx-item archivo' + (a.url === actual ? ' actual' : '') + '"><i class="fas fa-music"></i><span class="n" title="' + esc(a.nombre) + '">' + esc(a.nombre) + '</span>'
                + '<span class="m">' + tamano(a.tamano) + ' · ' + fecha(a.fecha) + '</span>'
                + '<button type="button" class="mx-btn verde" data-usar="' + esc(a.url) + '">' + (a.url === actual ? 'Elegido' : 'Usar') + '</button></div>';
        });
        if (!carpetas.length && !archivos.length) html += '<div class="mx-vacio">' + (q ? 'Nada coincide con la búsqueda.' : 'Carpeta vacía. Crea una subcarpeta o sube un archivo aquí.') + '</div>';
        lista.innerHTML = html;
    }

    function usar(url) {
        if (!destino) return;
        destino.value = url;
        destino.dispatchEvent(new Event('change', { bubbles: true }));
        const ok = document.querySelector('[data-elegido-para="' + destino.id + '"]');
        if (ok) { ok.textContent = '✓ Elegido: ' + decodeURIComponent(url.slice(C.urlRaiz.length + 1)); ok.style.display = 'block'; }
        cerrar();
    }

    function abrir(input) {
        destino = input;
        $('mx-titulo-texto').textContent = input.dataset.titulo || 'Carpeta de música';
        velo.classList.add('on');
        velo.setAttribute('aria-hidden', 'false');
        buscar.value = '';
        let inicio = carpetaDe(input.value);
        if (inicio === null) { try { inicio = localStorage.getItem('mx-carpeta') || ''; } catch (e) { inicio = ''; } }
        abrirCarpeta(inicio);
    }

    function cerrar() {
        if (subiendo && !confirm('Hay una subida en curso. Si cierras se cancela. ¿Cerrar?')) return;
        subiendo = false;
        velo.classList.remove('on');
        velo.setAttribute('aria-hidden', 'true');
    }

    async function crearCarpeta() {
        const nombre = $('mx-nueva').value.trim();
        if (!nombre) { $('mx-nueva').focus(); return; }
        decir('');
        try {
            const fd = new FormData(); fd.append('carpeta', carpeta); fd.append('nombre', nombre);
            const r = await pedir(C.crear, { method: 'POST', body: fd });
            $('mx-nueva').value = '';
            abrirCarpeta(r.carpeta);
        } catch (e) { decir(e.message); }
    }

    function idAleatorio() {
        const a = new Uint8Array(16); crypto.getRandomValues(a);
        return Array.from(a, (b) => b.toString(16).padStart(2, '0')).join('');
    }

    async function subirArchivo(archivo) {
        const ext = archivo.name.split('.').pop().toLowerCase();
        if (!C.tipos.includes(ext)) { decir('Tipo no permitido. Solo: ' + C.tipos.join(', ')); return; }
        if (archivo.size < 1 || archivo.size > C.maximo) { decir('El archivo está vacío o es demasiado grande.'); return; }
        decir('');
        const caja = document.createElement('div');
        caja.className = 'mx-subida';
        caja.innerHTML = '<i class="fas fa-upload"></i> <strong>' + esc(archivo.name) + '</strong> → /music/' + esc(carpeta) + ' <span class="pct">0%</span><div class="barra"><span></span></div>';
        cola.prepend(caja);
        const barra = caja.querySelector('.barra span'), pct = caja.querySelector('.pct');
        const total = Math.max(1, Math.ceil(archivo.size / C.trozo)), id = idAleatorio(), destinoCarpeta = carpeta;
        subiendo = true;
        $('mx-subir').disabled = true;
        try {
            let r = null;
            for (let i = 0; i < total; i++) {
                if (!subiendo) throw new Error('Subida cancelada.');
                const fd = new FormData();
                fd.append('id', id); fd.append('indice', i); fd.append('total', total); fd.append('tamano', archivo.size);
                fd.append('nombre', archivo.name); fd.append('carpeta', destinoCarpeta);
                fd.append('reemplazar', $('mx-reemplazar').checked ? '1' : '0');
                fd.append('trozo', archivo.slice(i * C.trozo, Math.min(archivo.size, (i + 1) * C.trozo)), 'trozo');
                let intentos = 0;
                for (;;) {
                    try { r = await pedir(C.subir, { method: 'POST', body: fd }); break; }
                    catch (e) { if (++intentos >= 3 || /no válid|permitido|corresponde|interrumpió|expiró/i.test(e.message)) throw e; await new Promise((ok) => setTimeout(ok, 1500 * intentos)); }
                }
                const p = Math.round(((i + 1) / total) * 100);
                barra.style.width = p + '%'; pct.textContent = p + '%';
            }
            caja.innerHTML = '<i class="fas fa-circle-check" style="color:#1db954;"></i> Subido: <strong>' + esc(r.ruta) + '</strong>';
            subiendo = false;
            usar(r.url);
        } catch (e) {
            caja.classList.add('mal');
            caja.innerHTML = '<i class="fas fa-triangle-exclamation"></i> ' + esc(archivo.name) + ': ' + esc(e.message);
        } finally {
            subiendo = false;
            $('mx-subir').disabled = false;
            if (velo.classList.contains('on') && carpeta === destinoCarpeta) abrirCarpeta(carpeta);
        }
    }

    document.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-explorador]');
        if (btn) { e.preventDefault(); abrir($(btn.dataset.explorador)); return; }
        if (!velo.classList.contains('on')) return;
        const usarBtn = e.target.closest('[data-usar]');
        if (usarBtn) { usar(usarBtn.dataset.usar); return; }
        const ir = e.target.closest('[data-ir]');
        if (ir && velo.contains(ir)) { buscar.value = ''; abrirCarpeta(ir.dataset.ir); return; }
        if (e.target === velo) cerrar();
    });
    $('mx-cerrar').addEventListener('click', cerrar);
    $('mx-crear').addEventListener('click', crearCarpeta);
    $('mx-nueva').addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); crearCarpeta(); } });
    $('mx-subir').addEventListener('click', () => inputArchivo.click());
    inputArchivo.addEventListener('change', () => { if (inputArchivo.files[0]) subirArchivo(inputArchivo.files[0]); inputArchivo.value = ''; });
    buscar.addEventListener('input', pintar);
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && velo.classList.contains('on')) cerrar(); });
    window.addEventListener('beforeunload', (e) => { if (subiendo) { e.preventDefault(); e.returnValue = ''; } });
})();
</script>
