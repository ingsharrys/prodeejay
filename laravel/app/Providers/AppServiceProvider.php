<?php

namespace App\Providers;

use App\Listeners\StripeEventListener;
use App\Support\Pasarelas;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Laravel\Cashier\Events\WebhookReceived;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Textos editados en el administrador encima de los archivos de idioma.
        $this->app->extend('translation.loader', fn ($cargador) => new \App\Translation\CargadorConTextos($cargador));

        // SEO de la respuesta en curso (las vistas lo completan y el layout lo imprime).
        $this->app->scoped(\App\Support\Seo::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Event::listen(WebhookReceived::class, StripeEventListener::class);

        // Credenciales de Square/PayPal guardadas en Administración → Pagos.
        Pasarelas::aplicar();

        // Si el sitio es https (APP_URL), todos los enlaces y recursos salen en
        // https aunque el proxy (Cloudflare en modo Flexible) llegue por http.
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }
    }
}
