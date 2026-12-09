# Prodeejay Remix — Plataforma Laravel

Nueva plataforma del sitio, construida en Laravel 12. Reemplaza a
WordPress/WooCommerce con una arquitectura limpia y escalable:

- **Catálogo**: tracks (audio, video, packs, sets) con DJ, artista, BPM,
  preview y archivo, importados desde WooCommerce.
- **Reproductor estilo Spotify** con barra de reproducción fija.
- **Páginas de DJs**: `/djs` y `/dj/nombre` con biografía y playlist.
- **Multi-idioma**: español e inglés (selector ES/EN en el menú).
- **Pagos con Stripe**: compras individuales (Stripe Checkout) y
  suscripciones con límite mensual de descargas (Laravel Cashier).
- **Reportes profesionales**: ventas por DJ por mes con gráfica de los
  últimos 12 meses y exportación CSV (`/admin/reportes`).

## Estructura

| Ruta | Qué hace |
|---|---|
| `app/Console/Commands/ImportWordPress.php` | `php artisan wp:import` — migra DJs, géneros, tracks, usuarios y pedidos desde la BD de WordPress |
| `app/Http/Controllers/` | Controladores públicos, de cuenta y admin |
| `app/Models/` | Dj, Genre, Track, Plan, Order, OrderItem, Download, User |
| `lang/es`, `lang/en` | Textos en ambos idiomas |
| `resources/views/` | Vistas Blade (diseño oscuro estilo Spotify) |

## Despliegue en Hostinger (`nuevo.prodeejayremix.com`)

WordPress sigue vendiendo en `prodeejayremix.com` mientras la plataforma nueva
corre en el subdominio, en la misma cuenta de Hostinger. Laravel lee la base de
WordPress para traerse canciones, clientes y pedidos con `wp:import`.

> En Hostinger el `php` de la terminal (8.1) es más viejo que el del sitio.
> Para Laravel usa siempre `/opt/alt/php83/usr/bin/php` (abajo: `$PHP`).

### 1. hPanel

- **Dominios → Subdominios**: crear `nuevo` (carpeta la que proponga, normalmente
  `public_html/nuevo`).
- **Bases de datos → Administración**: crear una base nueva con su usuario
  (ej. `u936058592_laravel`). Anota nombre, usuario y contraseña.
- **Correos**: crear el buzón `no-reply@prodeejayremix.com` (para "olvidé mi
  contraseña").
- **Avanzado → Configuración de PHP → Extensiones**: que estén activas
  `bcmath`, `pdo_mysql`, `mbstring`, `zip`, `fileinfo`.

### 2. Descargar el código (solo la carpeta `laravel/`)

```bash
cd ~
git clone --filter=blob:none --sparse https://github.com/ingsharrys/prodeejay.git app-prodeejay
cd app-prodeejay && git sparse-checkout set laravel
cd laravel && cp .env.example .env && nano .env
```

### 3. `.env` de producción

```
APP_NAME="Prodeejay Remix"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://nuevo.prodeejayremix.com

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_DATABASE=u936058592_laravel
DB_USERNAME=(usuario de la base nueva)
DB_PASSWORD=(su contraseña)

# Base de WordPress: los datos salen de  cd ~/public_html && wp config get DB_NAME
# (igual con DB_USER, DB_PASSWORD y DB_HOST)
WP_DB_HOST=127.0.0.1
WP_DB_DATABASE=
WP_DB_USERNAME=
WP_DB_PASSWORD=
WP_DB_PREFIX=3yWObt_

MAIL_MAILER=smtp
MAIL_SCHEME=smtps
MAIL_HOST=smtp.hostinger.com
MAIL_PORT=465
MAIL_USERNAME=no-reply@prodeejayremix.com
MAIL_PASSWORD=(contraseña del buzón)
MAIL_FROM_ADDRESS=no-reply@prodeejayremix.com
```

Los pagos (`PAYPAL_*`, `SQUARE_*`) y el login con Google (`GOOGLE_*`) se llenan
cuando tengas las credenciales; la tienda funciona sin ellos.

### 4. Instalar

```bash
bash ~/app-prodeejay/laravel/desplegar.sh
```

El script busca un PHP 8.2+, revisa las extensiones, instala dependencias,
genera `APP_KEY`, migra la base y prepara las cachés. Al terminar:

```bash
PHP=/opt/alt/php83/usr/bin/php
cd ~/app-prodeejay/laravel
$PHP artisan db:seed --force     # planes y datos base (no pisa precios existentes)
$PHP artisan cms:instalar        # páginas y menú por defecto
$PHP artisan admin:crear tu@correo.com   # la contraseña se pide oculta
$PHP artisan wp:import           # canciones, clientes y pedidos de WordPress
```

### 5. Apuntar el subdominio a `laravel/public`

Nunca a la raíz del proyecto (expondría el `.env`):

```bash
cd ~/public_html
mv nuevo nuevo.original-hostinger          # se guarda, no se borra
ln -s ~/app-prodeejay/laravel/public nuevo
echo "nuevo" >> .gitignore                 # public_html es un repo git
echo "nuevo.original-hostinger" >> .gitignore
```

Luego **hPanel → Seguridad → SSL**: activar el certificado de
`nuevo.prodeejayremix.com`.

### 6. Actualizaciones futuras

```bash
cd ~/app-prodeejay && git pull origin main
bash laravel/desplegar.sh
/opt/alt/php83/usr/bin/php laravel/artisan wp:import   # resincronizar con WordPress
```

`wp:import` se puede repetir cuantas veces quieras: crea lo nuevo y actualiza
lo existente sin tocar contraseñas, roles ni lo que editaste en Laravel.

### Traer datos de otro servidor

Si ya tenías la plataforma en otro servidor, después de importar su base y
copiar su carpeta `public/media`, cambia las URLs guardadas:

```bash
$PHP artisan urls:reemplazar http://servidor-anterior/ruta https://nuevo.prodeejayremix.com            # simula
$PHP artisan urls:reemplazar http://servidor-anterior/ruta https://nuevo.prodeejayremix.com --aplicar  # aplica
```

## Cambio definitivo de dominio (cuando todo esté probado)

1. Volver a correr `php artisan wp:import` para traer lo último.
2. En hPanel, cambiar el documento raíz del dominio principal para servir
   `laravel/public` (mismo método del paso 3).
3. Los usuarios existentes activan su cuenta con "¿Olvidaste tu
   contraseña?" (WordPress usa otro formato de hash y las contraseñas no
   se pueden migrar — es una limitación de seguridad, no un olvido).

## Notas

- Los archivos de música siguen en el servidor (carpeta `music/`) y los
  tracks guardan su URL (`file_url`), importada desde los atributos de
  WooCommerce.
- Requiere PHP 8.2+ con la extensión `bcmath` (en Hostinger: hPanel →
  Avanzado → Configuración PHP → extensiones). `desplegar.sh` lo verifica.
