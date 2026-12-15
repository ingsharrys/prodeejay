<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\Request;

/**
 * Listado de pedidos con cliente, método de pago y detalle de artículos.
 */
class OrderAdminController extends Controller
{
    public function index(Request $request)
    {
        $desde = $request->query('desde');
        $hasta = $request->query('hasta');
        $busca = trim((string) $request->query('q'));

        $orders = Order::with(['items.track.dj', 'user', 'plan'])
            ->where('status', '!=', 'pending')
            ->when($desde, fn ($q) => $q->where('paid_at', '>=', "{$desde} 00:00:00"))
            ->when($hasta, fn ($q) => $q->where('paid_at', '<=', "{$hasta} 23:59:59"))
            ->when($busca !== '', function ($q) use ($busca) {
                $q->where(function ($w) use ($busca) {
                    $w->where('customer_name', 'like', "%{$busca}%")
                        ->orWhere('customer_email', 'like', "%{$busca}%")
                        ->orWhereHas('user', function ($u) use ($busca) {
                            $u->where('name', 'like', "%{$busca}%")->orWhere('email', 'like', "%{$busca}%");
                        });
                });
            })
            ->latest('paid_at')
            ->paginate(30)
            ->withQueryString();

        return view('admin.orders.index', compact('orders', 'desde', 'hasta', 'busca'));
    }

    /** Detalle de un pedido: cliente, pago y artículos. */
    public function show(Order $order)
    {
        $order->load(['items.track.dj', 'items.track.genre', 'user', 'plan']);
        $user = $order->user;

        $cliente = null;
        if ($user) {
            $pagados = $user->orders()->where('status', 'paid');
            $cliente = [
                'pedidos' => (clone $pagados)->count(),
                'gastado' => (float) (clone $pagados)->sum('total'),
                'primera' => (clone $pagados)->min('paid_at'),
                'descargas' => $user->downloads()->count(),
                'plan' => $user->currentPlan(),
            ];
        }

        // Referencias del pago en cada pasarela (solo las que tenga).
        $referencias = array_filter([
            'Square (pedido)' => $order->square_order_id,
            'PayPal (orden)' => $order->paypal_order_id,
            'Stripe (sesión)' => $order->stripe_session_id,
            'Stripe (pago)' => $order->stripe_payment_intent,
            'App Store / Google Play (transacción)' => $order->store_transaction_id,
            'WooCommerce (pedido)' => $order->wp_order_id,
        ]);

        return view('admin.orders.show', compact('order', 'user', 'cliente', 'referencias'));
    }
}
