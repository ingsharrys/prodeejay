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

### 2. Descargar el código dentro de la carpeta del subdominio

WordPress está en `~/domains/prodeejayremix.com/public_html` y el subdominio en
su subcarpeta `nuevo/`. El código va en `nuevo/app` (solo la carpeta `laravel/`
del repositorio) y un `.htaccess` publica únicamente `app/laravel/public`; el
`.env`, el código y `.git` quedan inaccesibles desde la web.

```bash
cd ~/domains/prodeejayremix.com/public_html/nuevo
mkdir -p ~/respaldo-nuevo && (shopt -s dotglob; mv ./* ~/respaldo-nuevo/ 2>/dev/null; true)
git clone --filter=blob:none --no-checkout https://github.com/ingsharrys/prodeejay.git app
cd app && git sparse-checkout set --no-cone '/laravel/' && git checkout main
cp laravel/deploy/htaccess-subdominio ../.htaccess
echo "nuevo/" >> ~/domains/prodeejayremix.com/public_html/.gitignore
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

MAIL_MAILER=smtp
MAIL_SCHEME=smtps
MAIL_HOST=smtp.hostinger.com
MAIL_PORT=465
MAIL_USERNAME=no-reply@prodeejayremix.com
MAIL_PASSWORD=(contraseña del buzón)
MAIL_FROM_ADDRESS=no-reply@prodeejayremix.com
```

Los datos de la base de WordPress (`WP_DB_*`) no se escriben a mano: los copia
`php artisan wp:configurar` desde `wp-config.php` (paso 4), sin mostrar la contraseña.

Los pagos (`PAYPAL_*`, `SQUARE_*`) y el login con Google (`GOOGLE_*`) se llenan
cuando tengas las credenciales; la tienda funciona sin ellos.

### 4. Instalar

```bash
bash ~/domains/prodeejayremix.com/public_html/nuevo/app/laravel/desplegar.sh
```

El script busca un PHP 8.2+, revisa las extensiones, instala dependencias,
genera `APP_KEY`, migra la base y prepara las cachés. Al terminar:

```bash
PHP=php                          # o el PHP que indique desplegar.sh
cd ~/domains/prodeejayremix.com/public_html/nuevo/app/laravel
$PHP artisan db:seed --force     # planes y datos base (no pisa precios existentes)
$PHP artisan cms:instalar        # páginas y menú por defecto
$PHP artisan admin:crear tu@correo.com   # en Hostinger la contraseña se ve al escribir: no compartas la salida
$PHP artisan wp:configurar       # copia WP_DB_* desde wp-config.php y prueba la conexión
$PHP artisan wp:import           # canciones, clientes y pedidos de WordPress
```

### 5. SSL

**hPanel → Seguridad → SSL**: activar el certificado de `nuevo.prodeejayremix.com`.

### 6. Actualizaciones futuras

```bash
cd ~/domains/prodeejayremix.com/public_html/nuevo/app && git pull origin main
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

## Intercambio de dominios: Laravel en prodeejayremix.com, WordPress en nuevo.

`deploy/cambiar-dominios.sh` mueve los archivos sin tocar Cloudflare ni hPanel
(cada dominio sigue apuntando a su carpeta):

| Antes | Después |
|---|---|
| `public_html/` WordPress | `public_html/nuevo/` WordPress → nuevo.prodeejayremix.com |
| `public_html/nuevo/app/` Laravel | `public_html/plataforma/` Laravel → prodeejayremix.com |
| `public_html/music/` | no se mueve (los enlaces de descarga siguen iguales) |

El `.htaccess` del dominio principal manda todo a Laravel, sirve `/music` directo
y reenvía `wp-content/uploads` a WordPress para que las imágenes viejas sigan
funcionando. Al `.htaccess` de WordPress se le agrega un bloque que bloquea `.git`
y el acceso a `/nuevo` desde el dominio principal.

```bash
cp ~/domains/prodeejayremix.com/public_html/nuevo/app/laravel/deploy/cambiar-dominios.sh ~/
bash ~/cambiar-dominios.sh              # muestra el plan
bash ~/cambiar-dominios.sh --aplicar    # respalda, mueve, configura y verifica
bash ~/cambiar-dominios.sh --verificar  # repite las comprobaciones
bash ~/cambiar-dominios.sh --deshacer   # vuelve todo como estaba
```

Si los archivos ya se movieron a mano (Laravel en `public_html/app`, WordPress en otra
carpeta como `vieja/`), `--completar` detecta las carpetas y termina el cambio: devuelve
`music` a su lugar, renombra la carpeta de WordPress a `nuevo/`, mueve su `.git`, crea su
`.htaccess` si falta, escribe el `.htaccess` principal y ajusta las URLs.

```bash
bash ~/cambiar-dominios.sh --completar            # muestra el plan
bash ~/cambiar-dominios.sh --completar --aplicar  # lo hace
```

Después del cambio, las actualizaciones se hacen en `public_html/plataforma`:
`cd ~/domains/prodeejayremix.com/public_html/plataforma && git pull origin main && bash laravel/desplegar.sh`.
