#!/usr/bin/env bash
# Instala o actualiza la plataforma en el servidor: dependencias, base de
# datos y cachés. Se puede ejecutar todas las veces que haga falta.
#
#   bash ~/app-prodeejay/laravel/desplegar.sh
#
# En Hostinger el "php" de la terminal puede ser más viejo que el del sitio,
# así que se busca uno 8.2+ (o se indica con PHP_BIN=/ruta/a/php).
set -euo pipefail
cd "$(dirname "$0")"

PHP=""
for candidato in "${PHP_BIN:-}" php /opt/alt/php84/usr/bin/php /opt/alt/php83/usr/bin/php /opt/alt/php82/usr/bin/php php8.4 php8.3 php8.2; do
    [ -n "$candidato" ] && command -v "$candidato" >/dev/null 2>&1 || continue
    if "$candidato" -r 'exit(PHP_VERSION_ID >= 80200 ? 0 : 1);' 2>/dev/null; then
        PHP="$(command -v "$candidato")"
        break
    fi
done
if [ -z "$PHP" ]; then
    echo "No encontré PHP 8.2 o superior. Indícalo así: PHP_BIN=/ruta/a/php bash $0" >&2
    exit 1
fi
echo "→ PHP: $PHP ($("$PHP" -r 'echo PHP_VERSION;'))"

FALTAN="$("$PHP" -r 'foreach (["bcmath","ctype","curl","fileinfo","mbstring","openssl","pdo_mysql","tokenizer","xml","zip"] as $e) if (!extension_loaded($e)) echo $e, " ";')"
if [ -n "$FALTAN" ]; then
    echo "A este PHP le faltan extensiones: $FALTAN" >&2
    echo "Actívalas en hPanel → Avanzado → Configuración de PHP → Extensiones (o usa otro PHP con PHP_BIN=…)." >&2
    exit 1
fi

if [ ! -f .env ]; then
    echo "Falta el archivo .env en $(pwd). Créalo a partir de .env.example." >&2
    exit 1
fi

# Composer: si es el instalable de PHP (.phar) se ejecuta con el PHP elegido.
COMPOSER="$(command -v composer || true)"
if [ -z "$COMPOSER" ]; then
    echo "No encontré composer en este servidor." >&2
    exit 1
fi
echo "→ Instalando dependencias…"
# --no-scripts: en Hostinger proc_open está deshabilitado y los scripts de
# composer lo necesitan; el paso equivalente se ejecuta justo después.
if head -c 200 "$COMPOSER" 2>/dev/null | grep -q 'php'; then
    "$PHP" "$COMPOSER" install --no-dev --optimize-autoloader --no-interaction --no-scripts
else
    composer install --no-dev --optimize-autoloader --no-interaction --no-scripts
fi
if [ ! -f vendor/autoload.php ]; then
    echo "composer no dejó instaladas las dependencias (falta vendor/autoload.php)." >&2
    exit 1
fi
rm -f bootstrap/cache/packages.php bootstrap/cache/services.php
"$PHP" artisan package:discover --ansi

if ! grep -q '^APP_KEY=base64:' .env; then
    echo "→ Generando APP_KEY…"
    grep -q '^APP_KEY=' .env || printf '\nAPP_KEY=\n' >> .env
    "$PHP" artisan key:generate --force
fi

echo "→ Actualizando la base de datos…"
"$PHP" artisan migrate --force

echo "→ Preparando cachés…"
"$PHP" artisan optimize:clear
"$PHP" artisan config:cache
"$PHP" artisan route:cache
"$PHP" artisan view:cache

echo
echo "Listo. Para otros comandos usa este PHP:"
echo "  $PHP artisan …"
