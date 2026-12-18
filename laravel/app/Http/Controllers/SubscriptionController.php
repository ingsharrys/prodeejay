<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Plan;
use Illuminate\Http\Request;

/**
 * Suscripciones prepagadas: el usuario elige plan y periodo (1, 3, 6 o
 * 12 meses), paga con Square o PayPal y el plan se activa solo al
 * confirmarse el pago, sumando los meses al vencimiento vigente.
 */
class SubscriptionController extends Controller
{
    public const MESES = [1, 3, 6, 12];

    public function plans(Request $request)
    {
        return view('plans.index', [
            'plans'      => Plan::vendibles()->orderBy('price')->get(),
            'planActual' => $request->user()?->currentPlan(),
        ]);
    }

    /** Checkout de la suscripción (datos de facturación + método de pago). */
    public function subscribe(Request $request, Plan $plan)
    {
        // Solo planes activos y con precio. Un plan de $0 ya no se activa
        // con un clic (regalaba descargas): solo el administrador lo asigna.
        if (! $plan->esVendible()) {
            return redirect()->route('plans')->withErrors(['plan' => __('messages.sub_not_available')]);
        }

        $user = $request->user();

        $metodos = CheckoutPageController::metodos();
        if (empty($metodos)) {
            return redirect()->route('plans')->withErrors(['plan' => __('messages.sub_payments_off')]);
        }

        // Bono de la sesión: se valida aquí y el descuento se recalcula en
        // el navegador según los meses elegidos (y de nuevo al pagar).
        $bono = null;
        $bonoError = null;
        if ($codigo = $request->session()->get('bono')) {
            $meses = (int) old('meses', 1);
            [$bono, $desc, $bonoError] = \App\Models\Coupon::resolver($codigo, $user, 'planes', (float) $plan->price * $meses, [[(float) $plan->price, $meses]]);
            if (! $bono) {
                $request->session()->forget('bono');
            }
        }

        return view('plans.checkout', [
            'plan'      => $plan,
            'metodos'   => $metodos,
            'user'      => $user,
            'meses'     => self::MESES,
            'bono'      => $bono,
            'bonoError' => $bonoError,
        ]);
    }

    /** Crea el pedido de suscripción y envía al proveedor de pago. */
    public function subscribeStore(Request $request, Plan $plan)
    {
        if (! $plan->esVendible()) {
            return redirect()->route('plans')->withErrors(['plan' => __('messages.sub_not_available')]);
        }

        $metodos = CheckoutPageController::metodos();

        $data = $request->validate([
            'nombre'   => ['required', 'string', 'max:120'],
            'email'    => ['required', 'email', 'max:190'],
            'telefono' => ['nullable', 'string', 'max:40'],
            'pais'     => ['nullable', 'string', 'max:80'],
            'metodo'   => ['required', 'in:' . implode(',', array_keys($metodos))],
            'meses'    => ['required', 'integer', 'in:' . implode(',', self::MESES)],
        ]);

        $mesesPlan = (int) $data['meses'];
        $subtotal  = round((float) $plan->price * $mesesPlan, 2);

        [$bono, $descuento, $bonoError] = \App\Models\Coupon::resolver(
            $request->session()->get('bono'), $request->user(), 'planes', $subtotal, [[(float) $plan->price, $mesesPlan]]
        );
        if ($bonoError) {
            $request->session()->forget('bono');

            return back()->withInput()->withErrors(['bono' => $bonoError]);
        }

        $taxPct    = $metodos[$data['metodo']]['tax'];
        $taxMonto  = round(($subtotal - $descuento) * $taxPct / 100, 2);

        $order = Order::create([
            'user_id'          => $request->user()->id,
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

        if ($gratis = BonoController::confirmarGratis($order, $request)) {
            return $gratis;
        }

        $url = match ($data['metodo']) {
            'square' => app(SquareController::class)->iniciar($order),
            'paypal' => app(PayPalController::class)->iniciar($order),
            'stripe' => app(CheckoutController::class)->iniciar($order),
        };

        if (! $url) {
            $order->delete();

            return back()->withInput()->withErrors(['metodo' => __('messages.payment_error')]);
        }

        return redirect()->away($url);
    }

    /**
     * Portal de facturación de Stripe (solo cuando Stripe esté activo).
     */
    public function portal(Request $request)
    {
        if (! config('services.payments.stripe')) {
            return redirect()->route('account');
        }

        return $request->user()->redirectToBillingPortal(route('account'));
    }
}
