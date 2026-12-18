<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\DjController;
use App\Http\Controllers\DownloadController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\PlayerController;
use App\Http\Controllers\SubscriptionController;
use Illuminate\Support\Facades\Route;

/* Público */
Route::get('/', [HomeController::class, 'index'])->name('home');

Route::get('/musica', [PlayerController::class, 'index'])->name('player');
Route::get('/musica/{type}', [PlayerController::class, 'index'])
    ->whereIn('type', ['audio', 'video', 'pack', 'set'])->name('player.type');

Route::get('/djs', [DjController::class, 'index'])->name('djs');
Route::get('/dj/{dj}', [DjController::class, 'show'])->name('djs.show');

Route::get('/planes', [SubscriptionController::class, 'plans'])->name('plans');

Route::get('/playlists', [\App\Http\Controllers\PlaylistController::class, 'index'])->name('playlists');
Route::get('/playlist/{playlist}', [\App\Http\Controllers\PlaylistController::class, 'show'])->name('playlists.show');

/* Páginas del CMS */
Route::get('/p/{pagina:slug}', [\App\Http\Controllers\PageController::class, 'show'])->name('pages.show');

/* Sitemap para buscadores */
Route::get('/sitemap.xml', [\App\Http\Controllers\SitemapController::class, 'index'])->name('sitemap');
Route::get('/robots.txt', [\App\Http\Controllers\SitemapController::class, 'robots'])->name('robots');

/*
 * Retornos de pago: van FUERA del grupo auth. El pago puede volver en
 * un navegador sin sesión (por ejemplo desde la app móvil) y aun así
 * debe confirmarse: el pedido se identifica por el ID del proveedor.
 */
Route::get('/pago-exitoso', [CheckoutController::class, 'success'])->name('checkout.success');
Route::get('/paypal-retorno', [\App\Http\Controllers\PayPalController::class, 'return'])->name('paypal.return');
Route::get('/square-retorno', [\App\Http\Controllers\SquareController::class, 'return'])->name('square.return');

/* Idioma */
Route::get('/idioma/{locale}', [AccountController::class, 'setLocale'])->name('locale');

/* Carrito */
Route::get('/carrito', [CartController::class, 'index'])->name('cart.index');
Route::post('/carrito/{track}', [CartController::class, 'add'])->name('cart.add');
Route::delete('/carrito/{track}', [CartController::class, 'remove'])->name('cart.remove');
Route::get('/carrito-contador', [CartController::class, 'count'])->name('cart.count');

/* Autenticación */
Route::middleware('guest')->group(function () {
    Route::get('/entrar', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/entrar', [AuthController::class, 'login']);
    Route::get('/registro', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/registro', [AuthController::class, 'register']);
    Route::get('/recuperar', [AuthController::class, 'showForgot'])->name('password.request');
    Route::post('/recuperar', [AuthController::class, 'sendResetLink'])->name('password.email');
    Route::get('/restablecer/{token}', [AuthController::class, 'showReset'])->name('password.reset');
    Route::post('/restablecer', [AuthController::class, 'reset'])->name('password.update');
});

/* Usuarios autenticados */
Route::middleware('auth')->group(function () {
    Route::post('/salir', [AuthController::class, 'logout'])->name('logout');
    Route::get('/mi-cuenta', [AccountController::class, 'index'])->name('account');

    Route::get('/perfil', [\App\Http\Controllers\ProfileController::class, 'edit'])->name('profile');
    Route::put('/perfil', [\App\Http\Controllers\ProfileController::class, 'update'])->name('profile.update');
    Route::put('/perfil/contrasena', [\App\Http\Controllers\ProfileController::class, 'updatePassword'])->name('profile.password');

    Route::get('/finalizar-compra', [\App\Http\Controllers\CheckoutPageController::class, 'show'])->name('checkout.page');
    Route::post('/finalizar-compra', [\App\Http\Controllers\CheckoutPageController::class, 'store'])->name('checkout.page.store');

    Route::get('/pagar', [CheckoutController::class, 'checkout'])->name('checkout');
    Route::get('/pagar-paypal', [\App\Http\Controllers\PayPalController::class, 'checkout'])->name('paypal.checkout');
    Route::get('/pagar-square', [\App\Http\Controllers\SquareController::class, 'checkout'])->name('square.checkout');

    Route::get('/suscribirme/{plan}', [SubscriptionController::class, 'subscribe'])->name('subscribe');
    Route::post('/suscribirme/{plan}', [SubscriptionController::class, 'subscribeStore'])->name('subscribe.store');
    Route::post('/bono', [\App\Http\Controllers\BonoController::class, 'aplicar'])->name('bono.aplicar');
    Route::post('/bono/quitar', [\App\Http\Controllers\BonoController::class, 'quitar'])->name('bono.quitar');
    Route::get('/facturacion', [SubscriptionController::class, 'portal'])->name('billing');

    Route::get('/descargar/{track}', [DownloadController::class, 'download'])->name('download');
});

/* Panel del DJ (cada DJ ve solo sus reportes) */
Route::middleware(['auth', 'dj'])->prefix('panel-dj')->group(function () {
    Route::get('/', [\App\Http\Controllers\Dj\PanelController::class, 'index'])->name('dj.panel');
});

/* Administración */
Route::middleware(['auth', 'admin'])->prefix('admin')->group(function () {
    Route::get('/', [\App\Http\Controllers\Admin\DashboardController::class, 'index'])->name('admin.dashboard');

    Route::get('/generos', [\App\Http\Controllers\Admin\GenreAdminController::class, 'index'])->name('admin.genres');
    Route::post('/generos', [\App\Http\Controllers\Admin\GenreAdminController::class, 'store'])->name('admin.genres.store');
    Route::put('/generos/{genre}', [\App\Http\Controllers\Admin\GenreAdminController::class, 'update'])->name('admin.genres.update');
    Route::delete('/generos/{genre}', [\App\Http\Controllers\Admin\GenreAdminController::class, 'destroy'])->name('admin.genres.destroy');

    Route::get('/playlists', [\App\Http\Controllers\Admin\PlaylistAdminController::class, 'index'])->name('admin.playlists');
    Route::post('/playlists', [\App\Http\Controllers\Admin\PlaylistAdminController::class, 'store'])->name('admin.playlists.store');
    Route::get('/playlists/{playlist}', [\App\Http\Controllers\Admin\PlaylistAdminController::class, 'edit'])->name('admin.playlists.edit');
    Route::put('/playlists/{playlist}', [\App\Http\Controllers\Admin\PlaylistAdminController::class, 'update'])->name('admin.playlists.update');
    Route::delete('/playlists/{playlist}', [\App\Http\Controllers\Admin\PlaylistAdminController::class, 'destroy'])->name('admin.playlists.destroy');
    Route::post('/playlists/{playlist}/tracks/{track}', [\App\Http\Controllers\Admin\PlaylistAdminController::class, 'addTrack'])->name('admin.playlists.add');
    Route::delete('/playlists/{playlist}/tracks/{track}', [\App\Http\Controllers\Admin\PlaylistAdminController::class, 'removeTrack'])->name('admin.playlists.remove');

    Route::get('/pedidos', [\App\Http\Controllers\Admin\OrderAdminController::class, 'index'])->name('admin.orders');
    Route::get('/pedidos/{order}', [\App\Http\Controllers\Admin\OrderAdminController::class, 'show'])->whereNumber('order')->name('admin.orders.show');

    Route::get('/impuestos', [\App\Http\Controllers\Admin\TaxAdminController::class, 'index'])->name('admin.taxes');
    Route::put('/impuestos', [\App\Http\Controllers\Admin\TaxAdminController::class, 'update'])->name('admin.taxes.update');
    Route::get('/pagos', [\App\Http\Controllers\Admin\PaymentAdminController::class, 'index'])->name('admin.payments');
    Route::put('/pagos', [\App\Http\Controllers\Admin\PaymentAdminController::class, 'update'])->name('admin.payments.update');

    Route::get('/paginas', [\App\Http\Controllers\Admin\PageAdminController::class, 'index'])->name('admin.pages');
    Route::get('/paginas/nueva', [\App\Http\Controllers\Admin\PageAdminController::class, 'create'])->name('admin.pages.create');
    Route::post('/paginas/instalar', [\App\Http\Controllers\Admin\PageAdminController::class, 'instalar'])->name('admin.pages.instalar');
    Route::post('/paginas/vista-previa', [\App\Http\Controllers\Admin\PageAdminController::class, 'previewStore'])->name('admin.pages.preview.store');
    Route::get('/paginas/vista-previa', [\App\Http\Controllers\Admin\PageAdminController::class, 'previewShow'])->name('admin.pages.preview');
    Route::post('/paginas', [\App\Http\Controllers\Admin\PageAdminController::class, 'store'])->name('admin.pages.store');
    Route::get('/paginas/{page}/editar', [\App\Http\Controllers\Admin\PageAdminController::class, 'edit'])->name('admin.pages.edit');
    Route::put('/paginas/{page}', [\App\Http\Controllers\Admin\PageAdminController::class, 'update'])->name('admin.pages.update');
    Route::delete('/paginas/{page}', [\App\Http\Controllers\Admin\PageAdminController::class, 'destroy'])->name('admin.pages.destroy');
    Route::post('/paginas/portada', [\App\Http\Controllers\Admin\PageAdminController::class, 'setHome'])->name('admin.pages.home');

    Route::get('/menu', [\App\Http\Controllers\Admin\MenuAdminController::class, 'index'])->name('admin.menu');
    Route::post('/menu', [\App\Http\Controllers\Admin\MenuAdminController::class, 'store'])->name('admin.menu.store');
    Route::put('/menu/{item}', [\App\Http\Controllers\Admin\MenuAdminController::class, 'update'])->name('admin.menu.update');
    Route::delete('/menu/{item}', [\App\Http\Controllers\Admin\MenuAdminController::class, 'destroy'])->name('admin.menu.destroy');

    Route::get('/textos', [\App\Http\Controllers\Admin\TextoAdminController::class, 'index'])->name('admin.textos');
    Route::put('/textos', [\App\Http\Controllers\Admin\TextoAdminController::class, 'update'])->name('admin.textos.update');
    Route::post('/textos/restaurar', [\App\Http\Controllers\Admin\TextoAdminController::class, 'restaurar'])->name('admin.textos.restaurar');
    Route::get('/sitio', [\App\Http\Controllers\Admin\SiteAdminController::class, 'index'])->name('admin.site');
    Route::put('/sitio', [\App\Http\Controllers\Admin\SiteAdminController::class, 'update'])->name('admin.site.update');

    // Equipo: administradores, editores, vendedores y analistas
    Route::get('/equipo', [\App\Http\Controllers\Admin\UserAdminController::class, 'index'])->name('admin.users');
    Route::get('/equipo/nuevo', [\App\Http\Controllers\Admin\UserAdminController::class, 'create'])->name('admin.users.create');
    Route::post('/equipo', [\App\Http\Controllers\Admin\UserAdminController::class, 'store'])->name('admin.users.store');
    Route::get('/equipo/{user}/editar', [\App\Http\Controllers\Admin\UserAdminController::class, 'edit'])->name('admin.users.edit');
    Route::put('/equipo/{user}', [\App\Http\Controllers\Admin\UserAdminController::class, 'update'])->name('admin.users.update');
    Route::delete('/equipo/{user}', [\App\Http\Controllers\Admin\UserAdminController::class, 'destroy'])->name('admin.users.destroy');

    // Bonos de descuento
    Route::get('/bonos', [\App\Http\Controllers\Admin\CouponAdminController::class, 'index'])->name('admin.coupons');
    Route::get('/bonos/nuevo', [\App\Http\Controllers\Admin\CouponAdminController::class, 'create'])->name('admin.coupons.create');
    Route::post('/bonos', [\App\Http\Controllers\Admin\CouponAdminController::class, 'store'])->name('admin.coupons.store');
    Route::get('/bonos/clientes', [\App\Http\Controllers\Admin\CouponAdminController::class, 'clientes'])->name('admin.coupons.clientes');
    Route::get('/bonos/{coupon}/editar', [\App\Http\Controllers\Admin\CouponAdminController::class, 'edit'])->name('admin.coupons.edit');
    Route::put('/bonos/{coupon}', [\App\Http\Controllers\Admin\CouponAdminController::class, 'update'])->name('admin.coupons.update');
    Route::post('/bonos/{coupon}/estado', [\App\Http\Controllers\Admin\CouponAdminController::class, 'toggle'])->name('admin.coupons.toggle');
    Route::delete('/bonos/{coupon}', [\App\Http\Controllers\Admin\CouponAdminController::class, 'destroy'])->name('admin.coupons.destroy');

    Route::get('/seo', [\App\Http\Controllers\Admin\SeoAdminController::class, 'index'])->name('admin.seo');
    Route::put('/seo', [\App\Http\Controllers\Admin\SeoAdminController::class, 'update'])->name('admin.seo.update');
    Route::put('/seo/secciones', [\App\Http\Controllers\Admin\SeoAdminController::class, 'secciones'])->name('admin.seo.secciones');
    Route::put('/seo/pagina/{page}', [\App\Http\Controllers\Admin\SeoAdminController::class, 'pagina'])->name('admin.seo.pagina');

    Route::get('/suscripciones', [\App\Http\Controllers\Admin\SubscriptionAdminController::class, 'index'])->name('admin.subs');
    Route::post('/suscripciones/planes', [\App\Http\Controllers\Admin\SubscriptionAdminController::class, 'storePlan'])->name('admin.subs.plan.store');
    Route::put('/suscripciones/planes/{plan}', [\App\Http\Controllers\Admin\SubscriptionAdminController::class, 'updatePlan'])->name('admin.subs.plan.update');
    Route::post('/suscripciones/planes/{plan}/toggle', [\App\Http\Controllers\Admin\SubscriptionAdminController::class, 'togglePlan'])->name('admin.subs.plan.toggle');
    Route::post('/suscripciones/asignar', [\App\Http\Controllers\Admin\SubscriptionAdminController::class, 'assign'])->name('admin.subs.assign');
    Route::post('/suscripciones/cancelar-gratis', [\App\Http\Controllers\Admin\SubscriptionAdminController::class, 'revocarGratis'])->name('admin.subs.revoke-free');
    Route::delete('/suscripciones/{user}', [\App\Http\Controllers\Admin\SubscriptionAdminController::class, 'revoke'])->name('admin.subs.revoke');

    Route::post('/djs/{dj}/toggle', [\App\Http\Controllers\Admin\DjAdminController::class, 'toggle'])->name('admin.djs.toggle');
    Route::post('/djs/{dj}/acceso', [\App\Http\Controllers\Admin\DjAdminController::class, 'acceso'])->name('admin.djs.acceso');

    Route::get('/reportes', [ReportController::class, 'index'])->name('admin.reports');
    Route::get('/reportes/exportar', [ReportController::class, 'export'])->name('admin.reports.export');
    Route::get('/reportes/dj/{dj:id}', [ReportController::class, 'dj'])->name('admin.reports.dj');
    Route::get('/reportes/dj/{dj:id}/excel', [ReportController::class, 'djExcel'])->name('admin.reports.dj.excel');

    // Explorador de la carpeta /music (formulario de tracks).
    Route::get('/musica/carpetas', [\App\Http\Controllers\Admin\MusicaArchivosController::class, 'listar'])->name('admin.musica.listar');
    Route::post('/musica/carpetas', [\App\Http\Controllers\Admin\MusicaArchivosController::class, 'crearCarpeta'])->name('admin.musica.carpeta');
    Route::post('/musica/subir', [\App\Http\Controllers\Admin\MusicaArchivosController::class, 'subir'])->name('admin.musica.subir');

    Route::get('/tracks', [\App\Http\Controllers\Admin\TrackAdminController::class, 'index'])->name('admin.tracks');
    Route::get('/tracks/nuevo', [\App\Http\Controllers\Admin\TrackAdminController::class, 'create'])->name('admin.tracks.create');
    Route::post('/tracks', [\App\Http\Controllers\Admin\TrackAdminController::class, 'store'])->name('admin.tracks.store');
    Route::post('/tracks/previews/lote', [\App\Http\Controllers\Admin\TrackAdminController::class, 'previewsLote'])->name('admin.tracks.previews.lote');
    Route::post('/tracks/previews/reintentar', [\App\Http\Controllers\Admin\TrackAdminController::class, 'previewsReintentar'])->name('admin.tracks.previews.reintentar');
    Route::post('/tracks/{track}/preview', [\App\Http\Controllers\Admin\TrackAdminController::class, 'previewUno'])->name('admin.tracks.preview');
    Route::get('/tracks/{track}/editar', [\App\Http\Controllers\Admin\TrackAdminController::class, 'edit'])->name('admin.tracks.edit');
    Route::put('/tracks/{track}', [\App\Http\Controllers\Admin\TrackAdminController::class, 'update'])->name('admin.tracks.update');
    Route::delete('/tracks/{track}', [\App\Http\Controllers\Admin\TrackAdminController::class, 'destroy'])->name('admin.tracks.destroy');

    Route::get('/djs', [\App\Http\Controllers\Admin\DjAdminController::class, 'index'])->name('admin.djs');
    Route::get('/djs/nuevo', [\App\Http\Controllers\Admin\DjAdminController::class, 'create'])->name('admin.djs.create');
    Route::post('/djs', [\App\Http\Controllers\Admin\DjAdminController::class, 'store'])->name('admin.djs.store');
    Route::get('/djs/{dj}', [\App\Http\Controllers\Admin\DjAdminController::class, 'show'])->name('admin.djs.show');
    Route::get('/djs/{dj}/editar', [\App\Http\Controllers\Admin\DjAdminController::class, 'edit'])->name('admin.djs.edit');
    Route::put('/djs/{dj}', [\App\Http\Controllers\Admin\DjAdminController::class, 'update'])->name('admin.djs.update');
});

/*
 * URLs bonitas para las páginas del CMS (/packs, /sets-mixes, /video, ...).
 * Va al final: cualquier ruta explícita definida arriba tiene prioridad.
 */
Route::get('/{pagina:slug}', [\App\Http\Controllers\PageController::class, 'show'])
    ->where('pagina', '[a-z0-9\-]+')
    ->name('pages.pretty');
