<?php

namespace App\Http\Controllers;

use App\Models\Coupon;
use App\Models\Order;
use App\Models\Plan;
use App\Models\Track;
use Illuminate\Http\Request;

/**
 * Aplica o quita el bono de descuento en el checkout (canciones o planes).
 * El código queda en la sesión y se vuelve a validar al crear el pedido.
 */
class BonoController extends Controller
{
    public function aplicar(Request $request)
    {
        $codigo = Coupon::normalizar($request->input('bono'));
        if ($codigo === '') {
            return back()->withInput();
        }

        [$contexto, $subtotal, $unidades] = self::compra($request);
        [$bono, $descuento, $error] = Coupon::resolver($codigo, $request->user(), $contexto, $subtotal, $unidades);

        if (! $error && $bono && $descuento <= 0) {
            $error = __('messages.bono_no_discount');
        }
        if ($error) {
            $request->session()->forget('bono');

            return back()->withInput()->withErrors(['bono' => $error]);
        }

        $request->session()->put('bono', $bono->code);

        return back()->withInput()->with('status', __('messages.bono_applied', ['code' => $bono->code, 'desc' => $bono->resumen()]));
    }

    public function quitar(Request $request)
    {
        $request->session()->forget('bono');

        return back()->withInput();
    }

    /**
     * Contexto, subtotal y unidades ([precio, cantidad]) de la compra en curso.
     *
     * @return array{0: string, 1: float, 2: array}
     */
    public static function compra(Request $request, ?Plan $plan = null, ?int $meses = null): array
    {
        $plan ??= $request->filled('plan_id') ? Plan::find($request->input('plan_id')) : null;
        if ($plan) {
            $meses ??= max(1, (int) $request->input('meses', 1));

            return ['planes', round((float) $plan->price * $meses, 2), [[(float) $plan->price, $meses]]];
        }

        $tracks = Track::whereIn('id', array_keys($request->session()->get('cart', [])))->where('price', '>', 0)->get();

        return ['canciones', round((float) $tracks->sum('price'), 2), $tracks->map(fn ($t) => [(float) $t->price, 1])->all()];
    }

    /**
     * Si el bono cubre todo el pedido no hay nada que cobrar: se confirma
     * en el acto. Devuelve la respuesta, o null si hay que ir a pagar.
     */
    public static function confirmarGratis(Order $order, Request $request)
    {
        if ((float) $order->total > 0) {
            return null;
        }

        $order->update(['payment_method' => 'bono', 'payment_title' => 'Bono ' . $order->coupon_code]);
        $order->marcarPagada();
        $request->session()->forget('bono');

        if ($order->esSuscripcion()) {
            return redirect()->route('account')
                ->with('status', __('messages.bono_free_order') . ' ' . __('messages.sub_success', ['date' => $order->user?->fresh()->plan_expires_at?->format('d-m-Y')]));
        }

        $request->session()->forget('cart');

        return redirect()->route('checkout.success')->with('mensajeBono', __('messages.bono_free_order'));
    }
}
