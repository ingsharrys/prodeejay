<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\Track;
use App\Models\User;
use App\Support\TiendaApp;
use App\Support\TrackApi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/** Compras dentro de la app (Apple / Google) verificadas con RevenueCat. */
class TiendaApiController extends Controller
{
    /** La app compró una canción en la tienda: verificar y entregarla. */
    public function cancion(Request $request)
    {
        $datos = $request->validate([
            'track_id' => ['required', 'integer'],
            'transaccion' => ['nullable', 'string', 'max:200'],
            'plataforma' => ['required', 'in:ios,android'],
        ]);
        if (! TiendaApp::activo()) {
            return response()->json(['message' => __('movil.api.iap_no_configurado')], 422);
        }
        $track = Track::active()->findOrFail($datos['track_id']);

        try {
            TiendaApp::canjearCancion($request->user(), $track, $datos['transaccion'] ?? null, $datos['plataforma']);
        } catch (RuntimeException $e) {
            $mensaje = str_starts_with($e->getMessage(), 'RevenueCat') ? __('movil.api.iap_error_tienda') : $e->getMessage();

            return response()->json(['message' => $mensaje], 422);
        }

        return response()->json([
            'ok' => true,
            'track' => TrackApi::json($track->load(['dj', 'genre']), TrackApi::biblioteca($request->user())),
        ]);
    }

    /** Después de comprar un plan o de "Restaurar compras": aplicar lo vigente en la tienda. */
    public function sincronizar(Request $request)
    {
        if (! TiendaApp::activo()) {
            return response()->json(['message' => __('movil.api.iap_no_configurado')], 422);
        }
        try {
            $plan = TiendaApp::sincronizarPlan($request->user());
        } catch (Throwable) {
            return response()->json(['message' => __('movil.api.iap_error_tienda')], 502);
        }

        return response()->json(['plan' => $plan ? ['id' => $plan->id, 'nombre' => $plan->name] : null]);
    }

    /**
     * Webhook de RevenueCat (compras, renovaciones, vencimientos). Se valida
     * el encabezado Authorization y se toma como verdad lo que diga la API de
     * RevenueCat para ese cliente, no el cuerpo del aviso.
     */
    public function webhook(Request $request)
    {
        $secreto = (string) config('services.revenuecat.webhook');
        $recibido = (string) $request->header('Authorization');
        if ($secreto === '' || ! (hash_equals($secreto, $recibido) || hash_equals('Bearer '.$secreto, $recibido))) {
            return response()->json(['message' => 'No autorizado'], 401);
        }

        $evento = (array) $request->input('event', []);
        $user = User::find((int) ($evento['app_user_id'] ?? 0));
        if (! $user || ! TiendaApp::activo()) {
            return response()->json(['ok' => true, 'ignorado' => true]); // 200 para que RevenueCat no reintente
        }

        try {
            TiendaApp::sincronizarPlan($user);

            $plan = Plan::where('store_product_id', $evento['product_id'] ?? '')->first();

            // Reembolso hecho por Apple/Google: el plan termina ya.
            if ($plan && ($evento['type'] ?? '') === 'CANCELLATION' && ($evento['cancel_reason'] ?? '') === 'CUSTOMER_SUPPORT'
                && (int) $user->plan_id === $plan->id) {
                $user->update(['plan_expires_at' => now()]);
            }
            if ($plan && in_array($evento['type'] ?? '', ['INITIAL_PURCHASE', 'RENEWAL', 'PRODUCT_CHANGE'], true) && ! empty($evento['transaction_id'])) {
                TiendaApp::registrarCobroPlan(
                    $user, $plan, (string) $evento['transaction_id'],
                    (float) ($evento['price'] ?? $plan->price), (string) ($evento['store'] ?? ''),
                    ($evento['environment'] ?? '') === 'SANDBOX'
                );
            }
        } catch (Throwable $e) {
            Log::warning('Webhook RevenueCat: '.$e->getMessage());

            return response()->json(['message' => 'Reintentar'], 503); // RevenueCat reintenta
        }

        return response()->json(['ok' => true]);
    }
}
