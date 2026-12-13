#!/usr/bin/env bash
# Intercambia los sitios en Hostinger:
#   prodeejayremix.com        → plataforma Laravel
#   nuevo.prodeejayremix.com  → WordPress
#
# No se cambia nada en Cloudflare ni en hPanel: cada dominio sigue apuntando a
# la misma carpeta; lo que se mueve son los archivos.
#
#   Antes:  public_html/            WordPress (+ music/)
#           public_html/nuevo/app/  Laravel
#   Después: public_html/plataforma/ Laravel   (.htaccess nuevo en public_html)
#            public_html/nuevo/      WordPress
#            public_html/music/      la música NO se mueve
#
# Uso:
#   bash cambiar-dominios.sh              muestra el plan, no cambia nada
#   bash cambiar-dominios.sh --aplicar    hace el cambio (pide confirmación)
#   bash cambiar-dominios.sh --deshacer   vuelve todo como estaba
set -Eeuo pipefail

DOMINIO="${DOMINIO:-prodeejayremix.com}"
SUBDOMINIO="${SUBDOMINIO:-nuevo.$DOMINIO}"
PH="${PUBLIC_HTML:-$HOME/domains/$DOMINIO/public_html}"
SUB="$PH/nuevo"
APP_VIEJA="$SUB/app"
APP_NUEVA="$PH/plataforma"
URL_PRINCIPAL="${URL_PRINCIPAL:-https://$DOMINIO}"
URL_SUB="${URL_SUB:-https://$SUBDOMINIO}"
RESPALDO="${RESPALDO:-$HOME/respaldo-cambio-dominios}"
MANIFIESTO="$RESPALDO/movidos.txt"
WP="${WP_CLI:-wp}"
# Lo que se queda en public_html (no es de WordPress o lo comparten ambos sitios).
QUEDAN=(nuevo music plataforma .well-known cgi-bin)

ok()    { printf '  \033[32m✓\033[0m %s\n' "$*"; }
paso()  { printf '\n\033[1m→ %s\033[0m\n' "$*"; }
fallo() { printf '\n\033[31m✗ %s\033[0m\n' "$*" >&2; exit 1; }

buscar_php() {
    local c
    for c in "${PHP_BIN:-}" php /opt/alt/php84/usr/bin/php /opt/alt/php83/usr/bin/php /opt/alt/php82/usr/bin/php; do
        [ -n "$c" ] && command -v "$c" >/dev/null 2>&1 || continue
        if "$c" -r 'exit(PHP_VERSION_ID >= 80200 ? 0 : 1);' 2>/dev/null; then command -v "$c"; return; fi
    done
    fallo "No encontré PHP 8.2 o superior (indícalo con PHP_BIN=/ruta/a/php)."
}

se_queda() {
    local n="$1" q
    for q in "${QUEDAN[@]}"; do [ "$n" = "$q" ] && return 0; done
    return 1
}

elementos_wordpress() {
    find "$PH" -mindepth 1 -maxdepth 1 -printf '%f\n' | LC_ALL=C sort | while IFS= read -r n; do
        se_queda "$n" || printf '%s\n' "$n"
    done
}

# Cambia o agrega una variable en el .env de Laravel.
poner_env() {
    local archivo="$1" clave="$2" valor="$3"
    if grep -q "^${clave}=" "$archivo"; then
        sed -i "s#^${clave}=.*#${clave}=${valor}#" "$archivo"
    else
        printf '\n%s=%s\n' "$clave" "$valor" >> "$archivo"
    fi
}

# Reglas que se agregan arriba del .htaccess de WordPress (entre marcadores).
bloque_wordpress() {
    local dom="${DOMINIO//./\\.}"
    cat <<EOF
# BEGIN Prodeejay subdominio
# WordPress vive en $SUBDOMINIO. La carpeta .git nunca es accesible y, desde
# el dominio principal, /nuevo tampoco (las imágenes viejas de wp-content/uploads
# las reenvía el .htaccess principal).
<IfModule mod_rewrite.c>
RewriteEngine On
RewriteRule (^|/)\.git(/|\$) - [F,L]
RewriteCond %{HTTP_HOST} ^(www\.)?${dom}(:[0-9]+)?\$ [NC]
RewriteCond %{THE_REQUEST} \s/nuevo[/?\s] [NC]
RewriteRule ^ - [F,L]
</IfModule>
# END Prodeejay subdominio
EOF
}

quitar_bloque_wordpress() {
    local f="$1"
    [ -f "$f" ] && sed -i '/^# BEGIN Prodeejay subdominio$/,/^# END Prodeejay subdominio$/d' "$f"
    return 0
}

laravel_preparar() {
    local dir="$1"
    # Las cachés guardan rutas absolutas de la carpeta anterior.
    rm -f "$dir"/bootstrap/cache/*.php
    bash "$dir/desplegar.sh"
}

verificar() {
    paso "Verificando"
    local codigo cuerpo musica errores=0
    cuerpo="$(curl -s -L --max-time 20 "$URL_PRINCIPAL/" || true)"
    if grep -q 'css/app.css' <<<"$cuerpo"; then ok "$URL_PRINCIPAL muestra la plataforma Laravel"; else echo "  ✗ $URL_PRINCIPAL no muestra Laravel todavía"; errores=$((errores+1)); fi

    cuerpo="$(curl -s --max-time 20 "$URL_PRINCIPAL/plataforma/laravel/.env" || true)"
    if grep -q 'APP_KEY' <<<"$cuerpo"; then echo "  ✗ ¡El .env de Laravel es visible desde la web!"; errores=$((errores+1)); else ok "El .env de Laravel no es accesible"; fi

    codigo="$(curl -s -o /dev/null -w '%{http_code}' --max-time 20 "$URL_SUB/wp-login.php" || true)"
    if [ "$codigo" = "200" ]; then ok "$URL_SUB/wp-login.php responde (WordPress)"; else echo "  ✗ $URL_SUB/wp-login.php respondió $codigo"; errores=$((errores+1)); fi

    musica="$(cd "$PH" && find music -type f \( -iname '*.mp3' -o -iname '*.zip' -o -iname '*.mp4' \) -print -quit 2>/dev/null || true)"
    if [ -n "$musica" ]; then
        codigo="$(curl -s -o /dev/null -r 0-0 -w '%{http_code}' --max-time 20 "$URL_PRINCIPAL/$(sed 's/ /%20/g' <<<"$musica")" || true)"
        if [[ "$codigo" =~ ^20[06]$ ]]; then ok "La música se descarga ($musica)"; else echo "  ✗ $musica respondió $codigo"; errores=$((errores+1)); fi
    fi

    if [ "$errores" -gt 0 ]; then
        echo
        echo "  Hubo $errores comprobación(es) con problema. Si es caché, purga la caché de Cloudflare y del CDN de Hostinger y vuelve a probar con:"
        echo "    bash $0 --verificar"
        echo "  Para volver todo como estaba: bash $0 --deshacer"
    fi
}

plan() {
    echo "Carpeta pública: $PH"
    echo
    echo "Se moverán a $SUB (WordPress pasa a $URL_SUB):"
    elementos_wordpress | sed 's/^/    /'
    echo
    echo "Se quedan en public_html: ${QUEDAN[*]}"
    echo "Laravel: $APP_VIEJA → $APP_NUEVA  (pasa a $URL_PRINCIPAL)"
    echo "Respaldo y registro para deshacer: $RESPALDO"
}

comprobar_antes() {
    [ -d "$PH" ] || fallo "No existe $PH"
    [ -f "$PH/wp-config.php" ] || fallo "No encontré WordPress en $PH (¿ya se hizo el cambio? usa --deshacer para revertirlo)."
    [ -f "$APP_VIEJA/laravel/artisan" ] || fallo "No encontré Laravel en $APP_VIEJA/laravel"
    [ -f "$APP_VIEJA/laravel/.env" ] || fallo "Falta $APP_VIEJA/laravel/.env"
    [ ! -e "$APP_NUEVA" ] || fallo "Ya existe $APP_NUEVA; muévelo o bórralo antes."
    [ ! -e "$MANIFIESTO" ] || fallo "Ya hay un cambio registrado en $RESPALDO. Usa --deshacer o mueve esa carpeta."
    command -v "$WP" >/dev/null 2>&1 || fallo "No encontré WP-CLI ($WP)."
    "$WP" --path="$PH" option get home >/dev/null || fallo "WP-CLI no pudo leer WordPress."
    [ -d "$PH/music" ] || echo "  (aviso: no existe $PH/music)"
}

aplicar() {
    comprobar_antes
    plan
    echo
    read -r -p "Escribe CAMBIAR para continuar: " respuesta
    [ "$respuesta" = "CAMBIAR" ] || fallo "Cancelado. No se cambió nada."

    paso "Respaldos"
    mkdir -p "$RESPALDO"
    chmod 700 "$RESPALDO"
    "$WP" --path="$PH" db export "$RESPALDO/wordpress.sql" --quiet && ok "Base de WordPress → $RESPALDO/wordpress.sql"
    cp "$APP_VIEJA/laravel/.env" "$RESPALDO/laravel.env" && ok ".env de Laravel"
    {
        echo "HOME=$("$WP" --path="$PH" option get home)"
        echo "SITEURL=$("$WP" --path="$PH" option get siteurl)"
    } > "$RESPALDO/wordpress-urls.txt"
    elementos_wordpress > "$MANIFIESTO.tmp"
    trap 'echo; echo "Algo falló a mitad del cambio. Para volver todo como estaba: bash $0 --deshacer" >&2' ERR

    paso "Moviendo Laravel fuera de nuevo/"
    mv "$APP_VIEJA" "$APP_NUEVA" && ok "$APP_NUEVA"
    mkdir -p "$RESPALDO/nuevo-anterior"
    (shopt -s dotglob nullglob; for f in "$SUB"/*; do mv "$f" "$RESPALDO/nuevo-anterior/"; done)
    rmdir "$SUB"
    mkdir "$SUB"
    mv "$MANIFIESTO.tmp" "$MANIFIESTO"

    paso "Moviendo WordPress a nuevo/"
    while IFS= read -r n; do
        mv "$PH/$n" "$SUB/$n"
    done < "$MANIFIESTO"
    ok "$(wc -l < "$MANIFIESTO") elementos movidos"

    quitar_bloque_wordpress "$SUB/.htaccess"
    { bloque_wordpress; cat "$SUB/.htaccess" 2>/dev/null || true; } > "$SUB/.htaccess.nuevo"
    mv "$SUB/.htaccess.nuevo" "$SUB/.htaccess"
    ok "WordPress protegido: sin acceso a .git ni a /nuevo desde el dominio principal"

    paso "Dominio principal → Laravel"
    cp "$APP_NUEVA/laravel/deploy/htaccess-dominio-principal" "$PH/.htaccess"
    ok "$PH/.htaccess"

    paso "WordPress en $URL_SUB"
    "$WP" --path="$SUB" option update home "$URL_SUB" --quiet
    "$WP" --path="$SUB" option update siteurl "$URL_SUB" --quiet
    "$WP" --path="$SUB" cache flush --quiet 2>/dev/null || true
    "$WP" --path="$SUB" litespeed-purge all --quiet 2>/dev/null || true
    ok "home y siteurl actualizados"

    paso "Laravel en $URL_PRINCIPAL"
    poner_env "$APP_NUEVA/laravel/.env" APP_URL "$URL_PRINCIPAL"
    laravel_preparar "$APP_NUEVA/laravel"
    "$(buscar_php)" "$APP_NUEVA/laravel/artisan" urls:reemplazar "$URL_SUB" "$URL_PRINCIPAL" --aplicar
    trap - ERR

    verificar
    echo
    echo "Listo. Purga la caché de Cloudflare (Caching → Purge Everything) y, si lo tienes activo, el CDN de Hostinger."
}

deshacer() {
    [ -f "$MANIFIESTO" ] || fallo "No hay ningún cambio registrado en $RESPALDO."
    [ -d "$APP_NUEVA/laravel" ] || fallo "No encontré Laravel en $APP_NUEVA"
    read -r -p "Escribe DESHACER para volver todo como estaba: " respuesta
    [ "$respuesta" = "DESHACER" ] || fallo "Cancelado."

    paso "WordPress de vuelta a public_html"
    [ -f "$PH/.htaccess" ] && mv "$PH/.htaccess" "$RESPALDO/htaccess-dominio-principal.$(date +%s)"
    quitar_bloque_wordpress "$SUB/.htaccess"
    while IFS= read -r n; do
        if [ -e "$SUB/$n" ] || [ -L "$SUB/$n" ]; then mv "$SUB/$n" "$PH/$n"; fi
    done < "$MANIFIESTO"
    ok "Archivos devueltos"
    # shellcheck disable=SC1090
    . <(sed 's/^/WP_/' "$RESPALDO/wordpress-urls.txt")
    "$WP" --path="$PH" option update home "$WP_HOME" --quiet
    "$WP" --path="$PH" option update siteurl "$WP_SITEURL" --quiet
    "$WP" --path="$PH" cache flush --quiet 2>/dev/null || true
    "$WP" --path="$PH" litespeed-purge all --quiet 2>/dev/null || true
    ok "home y siteurl restaurados"

    paso "Laravel de vuelta a nuevo/app"
    local restos
    restos="$(find "$SUB" -mindepth 1 -maxdepth 1 | head -5)"
    if [ -n "$restos" ]; then
        mkdir -p "$RESPALDO/restos-en-nuevo"
        (shopt -s dotglob nullglob; for f in "$SUB"/*; do mv "$f" "$RESPALDO/restos-en-nuevo/"; done)
        echo "  (había archivos nuevos en nuevo/; quedaron en $RESPALDO/restos-en-nuevo)"
    fi
    (shopt -s dotglob nullglob; for f in "$RESPALDO/nuevo-anterior"/*; do mv "$f" "$SUB/"; done)
    mv "$APP_NUEVA" "$APP_VIEJA"
    # Las URLs de archivos subidos a Laravel (/media) vuelven al subdominio.
    "$(buscar_php)" "$APP_VIEJA/laravel/artisan" urls:reemplazar "$URL_PRINCIPAL/media/" "$URL_SUB/media/" --aplicar
    poner_env "$APP_VIEJA/laravel/.env" APP_URL "$URL_SUB"
    laravel_preparar "$APP_VIEJA/laravel"

    mv "$RESPALDO" "$RESPALDO.deshecho-$(date +%Y%m%d-%H%M%S)"
    echo
    echo "Listo: WordPress volvió a $URL_PRINCIPAL y Laravel a $URL_SUB."
}

case "${1:-}" in
    --aplicar)   aplicar ;;
    --deshacer)  deshacer ;;
    --verificar) verificar ;;
    "")          comprobar_antes; plan; echo; echo "Nada cambió. Para hacerlo: bash $0 --aplicar" ;;
    *)           fallo "Opción desconocida: $1 (usa --aplicar, --deshacer o --verificar)" ;;
esac
