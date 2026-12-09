<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Pasarelas;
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
        ]);
    }

    public function update(Request $request)
    {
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
