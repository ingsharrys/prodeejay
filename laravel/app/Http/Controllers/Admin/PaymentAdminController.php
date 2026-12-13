<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\Track;
use App\Support\Pasarelas;
use App\Support\TiendaApp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Administración → Pagos: credenciales de Square y PayPal.
 */
class PaymentAdminController extends Controller
{
    public function index()
    {
        $origen = fn (string $clave) => Pasarelas::leer($clave) !== null ? 'admin' : 'env';

        return view('admin.payments.index', [
            'square' => [
                'mode' => config('services.square.mode') === 'live' ? 'live' : 'sandbox',
                'token' => Pasarelas::oculta(config('services.square.access_token')),
                'token_origen' => $origen('pay_square_token'),
                'location' => config('services.square.location_id'),
                'prueba' => $this->probarSquare(),
            ],
            'paypal' => [
                'mode' => config('services.paypal.mode') === 'live' ? 'live' : 'sandbox',
                'client_id' => config('services.paypal.client_id'),
                'secret' => Pasarelas::oculta(config('services.paypal.secret')),
                'secret_origen' => $origen('pay_paypal_secret'),
                'prueba' => $this->probarPaypal(),
            ],
            'tienda' => $this->datosTienda(),
        ]);
    }

    /** Compras dentro de la app (Apple / Google vía RevenueCat). */
    private function datosTienda(): array
    {
        $niveles = TiendaApp::niveles();
        // Precios de canciones activas que todavía no tienen producto en la tienda.
        $sinProducto = Track::active()->selectRaw('price, count(*) as total')->groupBy('price')->orderBy('price')->get()
            ->filter(fn ($p) => TiendaApp::productoParaPrecio((float) $p->price) === null)
            ->map(fn ($p) => ['precio' => (float) $p->price, 'total' => (int) $p->total])->values();

        $prueba = null;
        if (config('services.revenuecat.secret')) {
            try {
                TiendaApp::cliente('prueba-conexion-admin');
                $prueba = ['ok' => true, 'mensaje' => 'Conectado con RevenueCat.'];
            } catch (Throwable $e) {
                $prueba = ['ok' => false, 'mensaje' => str_contains($e->getMessage(), '401')
                    ? 'RevenueCat rechazó la clave secreta (debe empezar por sk_).'
                    : 'No se pudo contactar a RevenueCat: '.$e->getMessage()];
            }
        }

        return [
            'activo' => TiendaApp::activo(),
            'secreto' => Pasarelas::oculta(config('services.revenuecat.secret')),
            'webhook' => Pasarelas::oculta(config('services.revenuecat.webhook')),
            'ios' => config('services.revenuecat.ios'),
            'android' => config('services.revenuecat.android'),
            'niveles' => $niveles ?: [['precio' => 1.99, 'producto' => '']],
            'planes' => Plan::orderBy('price')->get(['id', 'name', 'price', 'store_product_id']),
            'sin_producto' => $sinProducto,
            'url_webhook' => url('/api/revenuecat/webhook'),
            'prueba' => $prueba,
        ];
    }

    private function guardarTienda(Request $request)
    {
        $request->validate([
            'rc_secret' => ['nullable', 'string', 'max:200'],
            'rc_webhook' => ['nullable', 'string', 'max:200'],
            'rc_ios' => ['nullable', 'string', 'max:200'],
            'rc_android' => ['nullable', 'string', 'max:200'],
            'niveles' => ['array'],
            'niveles.*.precio' => ['nullable', 'numeric', 'min:0.01', 'max:999'],
            'niveles.*.producto' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9._-]*$/'],
            'planes' => ['array'],
            'planes.*' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9._-]*$/'],
        ], ['regex' => 'Los ids de producto solo pueden tener letras, números, puntos, guiones y guion bajo.']);

        if ($request->boolean('quitar')) {
            foreach (['pay_rc_secret', 'pay_rc_webhook', 'pay_rc_ios', 'pay_rc_android'] as $clave) {
                Pasarelas::guardar($clave, '');
            }

            return back()->with('status', 'Compras en la app desactivadas: la app vuelve a usar los pagos web.');
        }

        foreach (['rc_secret' => 'pay_rc_secret', 'rc_webhook' => 'pay_rc_webhook'] as $campo => $clave) {
            if (filled($request->input($campo))) {
                Pasarelas::guardar($clave, $request->input($campo));
            }
        }
        Pasarelas::guardar('pay_rc_ios', $request->input('rc_ios', ''));
        Pasarelas::guardar('pay_rc_android', $request->input('rc_android', ''));

        $niveles = collect($request->input('niveles', []))
            ->filter(fn ($n) => filled($n['precio'] ?? null) && filled($n['producto'] ?? null))
            ->map(fn ($n) => ['precio' => round((float) $n['precio'], 2), 'producto' => trim($n['producto'])])
            ->unique('precio')->sortBy('precio')->values()->all();
        Setting::set('iap_niveles', json_encode($niveles));

        foreach ((array) $request->input('planes', []) as $id => $producto) {
            Plan::whereKey((int) $id)->update(['store_product_id' => trim((string) $producto) ?: null]);
        }

        return back()->with('status', 'Compras en la app guardadas.');
    }

    public function update(Request $request)
    {
        if ($request->input('pasarela') === 'tienda') {
            return $this->guardarTienda($request);
        }

        $datos = $request->validate([
            'pasarela' => ['required', 'in:square,paypal'],
            'mode' => ['required', 'in:sandbox,live'],
            'token' => ['nullable', 'string', 'max:500'],
            'location' => ['nullable', 'string', 'max:100'],
            'client_id' => ['nullable', 'string', 'max:200'],
            'secret' => ['nullable', 'string', 'max:500'],
            'quitar' => ['nullable'],
        ]);

        if ($datos['pasarela'] === 'square') {
            if ($request->boolean('quitar')) {
                foreach (['pay_square_token', 'pay_square_location', 'pay_square_mode'] as $clave) {
                    Pasarelas::guardar($clave, '');
                }

                return back()->with('status', 'Credenciales de Square quitadas del administrador.');
            }
            Pasarelas::guardar('pay_square_mode', $datos['mode']);
            // Si se deja vacío el token se conserva el que ya estaba.
            if (filled($datos['token'] ?? null)) {
                Pasarelas::guardar('pay_square_token', $datos['token']);
            }
            Pasarelas::guardar('pay_square_location', $datos['location'] ?? '');

            return back()->with('status', 'Square guardado. Revisa abajo el resultado de la prueba de conexión.');
        }

        if ($request->boolean('quitar')) {
            foreach (['pay_paypal_client_id', 'pay_paypal_secret', 'pay_paypal_mode'] as $clave) {
                Pasarelas::guardar($clave, '');
            }

            return back()->with('status', 'Credenciales de PayPal quitadas del administrador.');
        }
        Pasarelas::guardar('pay_paypal_mode', $datos['mode']);
        Pasarelas::guardar('pay_paypal_client_id', $datos['client_id'] ?? '');
        if (filled($datos['secret'] ?? null)) {
            Pasarelas::guardar('pay_paypal_secret', $datos['secret']);
        }

        return back()->with('status', 'PayPal guardado. Revisa abajo el resultado de la prueba de conexión.');
    }

    /**
     * Pide a Square las ubicaciones de la cuenta: confirma que el token sirve
     * y permite elegir el Location ID sin copiarlo a mano.
     *
     * @return array{ok:bool, mensaje:string, ubicaciones:array<int,array{id:string,nombre:string}>}|null
     */
    private function probarSquare(): ?array
    {
        $token = config('services.square.access_token');
        if (! $token) {
            return null;
        }
        $base = config('services.square.mode') === 'live'
            ? 'https://connect.squareup.com'
            : 'https://connect.squareupsandbox.com';

        try {
            $r = Http::withToken($token)->withHeaders(['Square-Version' => '2025-01-23'])
                ->timeout(8)->get($base.'/v2/locations');
        } catch (Throwable $e) {
            return ['ok' => false, 'mensaje' => 'No se pudo contactar a Square: '.$e->getMessage(), 'ubicaciones' => []];
        }

        if ($r->status() === 401) {
            return ['ok' => false, 'mensaje' => 'Square rechazó el token. Revisa que sea el Access Token del modo elegido (Sandbox o Producción).', 'ubicaciones' => []];
        }
        if (! $r->successful()) {
            return ['ok' => false, 'mensaje' => 'Square respondió con error '.$r->status().': '.($r->json('errors.0.detail') ?? ''), 'ubicaciones' => []];
        }

        $ubicaciones = collect($r->json('locations', []))
            ->filter(fn ($l) => ($l['status'] ?? 'ACTIVE') === 'ACTIVE')
            ->map(fn ($l) => ['id' => $l['id'], 'nombre' => trim(($l['name'] ?? 'Sin nombre').' · '.($l['currency'] ?? ''), ' ·')])
            ->values()->all();

        $location = config('services.square.location_id');
        if (! $location) {
            return ['ok' => false, 'mensaje' => 'El token funciona. Falta elegir la ubicación (Location) y guardar.', 'ubicaciones' => $ubicaciones];
        }
        if (! collect($ubicaciones)->contains('id', $location)) {
            return ['ok' => false, 'mensaje' => 'El token funciona, pero la ubicación guardada no pertenece a esta cuenta o está inactiva. Elige una de la lista.', 'ubicaciones' => $ubicaciones];
        }

        return ['ok' => true, 'mensaje' => 'Conectado. Los clientes ya pueden pagar con tarjeta.', 'ubicaciones' => $ubicaciones];
    }

    /** @return array{ok:bool, mensaje:string}|null */
    private function probarPaypal(): ?array
    {
        $id = config('services.paypal.client_id');
        $secret = config('services.paypal.secret');
        if (! $id || ! $secret) {
            return $id ? ['ok' => false, 'mensaje' => 'Falta el Secret.'] : null;
        }
        $base = config('services.paypal.mode') === 'live'
            ? 'https://api-m.paypal.com'
            : 'https://api-m.sandbox.paypal.com';

        try {
            $r = Http::asForm()->withBasicAuth($id, $secret)->timeout(8)
                ->post($base.'/v1/oauth2/token', ['grant_type' => 'client_credentials']);
        } catch (Throwable $e) {
            return ['ok' => false, 'mensaje' => 'No se pudo contactar a PayPal: '.$e->getMessage()];
        }

        return $r->successful()
            ? ['ok' => true, 'mensaje' => 'Conectado. Los clientes ya pueden pagar con PayPal.']
            : ['ok' => false, 'mensaje' => 'PayPal rechazó las credenciales. Revisa Client ID, Secret y el modo (Sandbox o Live).'];
    }
}
