<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\CheckoutPageController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\PayPalController;
use App\Http\Controllers\SquareController;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Plan;
use App\Models\Track;
use Illuminate\Http\Request;

/**
 * Compras desde la app móvil: canciones y suscripciones.
 * El pago se hace en la página segura del proveedor (Square/PayPal):
 * la API crea el pedido y devuelve la URL; la app la abre en el
 * navegador y el plan o la compra se confirma al volver el pago.
 */
class PurchaseApiController extends Controller
{
    public function comprar(Request $request)
    {
        $metodos = CheckoutPageController::metodos();
        if (empty($metodos)) {
            return response()->json(['message' => __('movil.api.pagos_no_configurados')], 422);
        }

        $data = $request->validate([
            'tracks'   => ['required', 'array', 'min:1', 'max:50'],
            'tracks.*' => ['integer'],
            'metodo'   => ['required', 'in:' . implode(',', array_keys($metodos))],
            'nombre'   => ['required', 'string', 'max:120'],
            'email'    => ['required', 'email', 'max:190'],
            'telefono' => ['nullable', 'string', 'max:40'],
            'pais'     => ['nullable', 'string', 'max:80'],
            'bono'     => ['nullable', 'string', 'max:40'],
        ]);

        $tracks = Track::active()->whereIn('id', $data['tracks'])->get();
        if ($tracks->isEmpty()) {
            return response()->json(['message' => __('movil.api.no_disponibles')], 422);
        }

        $subtotal = round($tracks->sum(fn ($t) => (float) $t->price), 2);
        [$bono, $descuento, $bonoError] = Coupon::resolver($data['bono'] ?? null, $request->user(), 'canciones', $subtotal, $tracks->map(fn ($t) => [(float) $t->price, 1])->all());
        if ($bonoError) {
            return response()->json(['message' => $bonoError], 422);
        }
        $taxPct   = $metodos[$data['metodo']]['tax'];
        $taxMonto = round(($subtotal - $descuento) * $taxPct / 100, 2);

        $order = Order::create([
            'user_id'          => $request->user()->id,
            'status'           => 'pending',
            'subtotal'         => $subtotal,
            'tax_pct'          => $taxPct,
            'tax_amount'       => $taxMonto,
            'total'            => round($subtotal - $descuento + $taxMonto, 2),
            'currency'         => 'usd',
            'payment_method'   => $data['metodo'],
            'payment_title'    => $metodos[$data['metodo']]['titulo'],
            'customer_name'    => $data['nombre'],
            'customer_email'   => $data['email'],
            'customer_phone'   => $data['telefono'] ?? null,
            'customer_country' => $data['pais'] ?? null,
            'coupon_id'        => $bono?->id,
            'coupon_code'      => $bono?->code,
            'discount_amount'  => $descuento,
        ]);

        foreach ($tracks as $track) {
            $order->items()->create([
                'track_id' => $track->id,
                'name'     => $track->title,
                'price'    => $track->price,
                'quantity' => 1,
            ]);
        }

        if ($pagado = $this->gratis($order)) {
            return $pagado;
        }

        $url = $this->urlDePago($data['metodo'], $order);
        if (! $url) {
            $order->items()->delete();
            $order->delete();

            return response()->json(['message' => __('movil.api.pago_no_iniciado')], 502);
        }

        return response()->json(['pedido' => $order->id, 'url' => $url]);
    }

    public function suscribirme(Request $request)
    {
        $metodos = CheckoutPageController::metodos();

        $data = $request->validate([
            'plan_id'  => ['required', 'integer', 'exists:plans,id'],
            'meses'    => ['required', 'integer', 'in:1,3,6,12'],
            'metodo'   => ['nullable', 'string'],
            'nombre'   => ['required', 'string', 'max:120'],
            'email'    => ['required', 'email', 'max:190'],
            'telefono' => ['nullable', 'string', 'max:40'],
            'pais'     => ['nullable', 'string', 'max:80'],
            'bono'     => ['nullable', 'string', 'max:40'],
        ]);

        $plan = Plan::where('active', true)->findOrFail((int) $data['plan_id']);
        $user = $request->user();

        // Planes gratuitos: activación inmediata.
        if ((float) $plan->price <= 0) {
            $base = ($user->plan_id == $plan->id && $user->plan_expires_at?->isFuture()) ? $user->plan_expires_at : now();
            $user->update(['plan_id' => $plan->id, 'plan_expires_at' => $base->copy()->addMonths(1)]);

            return response()->json(['activado' => true, 'vence' => $user->plan_expires_at->toDateString()]);
        }

        if (empty($metodos) || ! isset($metodos[$data['metodo'] ?? ''])) {
            return response()->json(['message' => __('movil.api.metodo_invalido')], 422);
        }

        $mesesPlan = (int) $data['meses'];
        $subtotal  = round((float) $plan->price * $mesesPlan, 2);
        [$bono, $descuento, $bonoError] = Coupon::resolver($data['bono'] ?? null, $user, 'planes', $subtotal, [[(float) $plan->price, $mesesPlan]]);
        if ($bonoError) {
            return response()->json(['message' => $bonoError], 422);
        }
        $taxPct    = $metodos[$data['metodo']]['tax'];
        $taxMonto  = round(($subtotal - $descuento) * $taxPct / 100, 2);

        $order = Order::create([
            'user_id'          => $user->id,
            'plan_id'          => $plan->id,
            'plan_months'      => $mesesPlan,
            'status'           => 'pending',
            'subtotal'         => $subtotal,
            'tax_pct'          => $taxPct,
            'tax_amount'       => $taxMonto,
            'total'            => round($subtotal - $descuento + $taxMonto, 2),
            'currency'         => 'usd',
            'payment_method'   => $data['metodo'],
            'payment_title'    => $metodos[$data['metodo']]['titulo'],
            'customer_name'    => $data['nombre'],
            'customer_email'   => $data['email'],
            'customer_phone'   => $data['telefono'] ?? null,
            'customer_country' => $data['pais'] ?? null,
            'coupon_id'        => $bono?->id,
            'coupon_code'      => $bono?->code,
            'discount_amount'  => $descuento,
        ]);

        if ($pagado = $this->gratis($order)) {
            return $pagado;
        }

        $url = $this->urlDePago($data['metodo'], $order);
        if (! $url) {
            $order->delete();

            return response()->json(['message' => __('movil.api.pago_no_iniciado')], 502);
        }

        return response()->json(['pedido' => $order->id, 'url' => $url]);
    }

    /** Estado de un pedido (la app consulta al volver del navegador). */
    public function pedido(Request $request, Order $order)
    {
        abort_unless($order->user_id === $request->user()->id, 404);

        return response()->json([
            'id'     => $order->id,
            'estado' => $order->status,
            'total'  => (float) $order->total,
        ]);
    }

    /** Entrega la URL de descarga si el usuario tiene derecho (compra o plan). */
    public function descargar(Request $request, Track $track)
    {
        $user = $request->user();

        if (! $track->file_url) {
            return response()->json(['message' => __('movil.api.archivo_no_disponible')], 404);
        }

        $porCompra = $user->hasPurchased($track);

        if (! $porCompra) {
            $plan = $user->currentPlan();
            if (! $plan) {
                return response()->json(['message' => __('movil.api.necesitas_comprar')], 403);
            }
            // Si ya la agregó antes con su plan, volver a bajarla no gasta otra descarga.
            if (! $user->downloads()->where('track_id', $track->id)->exists()) {
                if ($user->downloadsRemaining() <= 0) {
                    return response()->json(['message' => __('movil.api.limite_descargas')], 403);
                }
                $user->downloads()->create(['track_id' => $track->id]);
            }
        }

        return response()->json(['url' => \App\Support\TrackApi::https($track->file_url)]);
    }

    /**
     * Revisa un bono antes de pagar: {bono, tracks[]} o {bono, plan_id, meses}.
     * Devuelve el descuento o el motivo por el que no aplica.
     */
    public function validarBono(Request $request)
    {
        $data = $request->validate([
            'bono'     => ['required', 'string', 'max:40'],
            'tracks'   => ['nullable', 'array', 'max:50'],
            'tracks.*' => ['integer'],
            'plan_id'  => ['nullable', 'integer'],
            'meses'    => ['nullable', 'integer', 'in:1,3,6,12'],
        ]);

        if (! empty($data['plan_id'])) {
            $plan = Plan::where('active', true)->findOrFail((int) $data['plan_id']);
            $meses = (int) ($data['meses'] ?? 1);
            [$contexto, $subtotal, $unidades] = ['planes', round((float) $plan->price * $meses, 2), [[(float) $plan->price, $meses]]];
        } else {
            $tracks = Track::active()->whereIn('id', $data['tracks'] ?? [])->where('price', '>', 0)->get();
            [$contexto, $subtotal, $unidades] = ['canciones', round((float) $tracks->sum('price'), 2), $tracks->map(fn ($t) => [(float) $t->price, 1])->all()];
        }

        [$bono, $descuento, $error] = Coupon::resolver($data['bono'], $request->user(), $contexto, $subtotal, $unidades);
        if (! $error && $descuento <= 0) {
            $error = __('messages.bono_no_discount');
        }
        if ($error) {
            return response()->json(['valido' => false, 'message' => $error], 422);
        }

        return response()->json([
            'valido'    => true,
            'codigo'    => $bono->code,
            'resumen'   => $bono->resumen(),
            'subtotal'  => $subtotal,
            'descuento' => $descuento,
        ]);
    }

    /** Pedido cubierto por completo con un bono: se confirma sin pasarela. */
    private function gratis(Order $order)
    {
        if ((float) $order->total > 0) {
            return null;
        }
        $order->update(['payment_method' => 'bono', 'payment_title' => 'Bono ' . $order->coupon_code]);
        $order->marcarPagada();

        return response()->json(['pedido' => $order->id, 'pagado' => true, 'url' => null]);
    }

    private function urlDePago(string $metodo, Order $order): ?string
    {
        return match ($metodo) {
            'square' => app(SquareController::class)->iniciar($order),
            'paypal' => app(PayPalController::class)->iniciar($order),
            'stripe' => app(CheckoutController::class)->iniciar($order),
            default  => null,
        };
    }
}
