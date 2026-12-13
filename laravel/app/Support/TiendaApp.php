<?php

namespace App\Support;

use App\Models\Order;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\Track;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Compras dentro de la app (Apple In-App Purchase y Google Play Billing)
 * verificadas con RevenueCat, que es la fuente de verdad de lo pagado.
 *
 * - Canciones: un producto "consumible" por nivel de precio (ej. cancion_199
 *   = $1.99). La app dice qué canción compró y aquí se comprueba con
 *   RevenueCat que esa compra existe y no se ha usado antes.
 * - Planes: suscripciones de la tienda (plans.store_product_id); se activan
 *   con el webhook de RevenueCat o al sincronizar desde la app.
 */
class TiendaApp
{
    public static function activo(): bool
    {
        return filled(config('services.revenuecat.secret'))
            && (filled(config('services.revenuecat.ios')) || filled(config('services.revenuecat.android')));
    }

    /** Niveles de precio: [['precio' => 1.99, 'producto' => 'cancion_199'], ...] */
    public static function niveles(): array
    {
        $niveles = json_decode((string) Setting::get('iap_niveles', '[]'), true);

        return array_values(array_filter(is_array($niveles) ? $niveles : [], fn ($n) => isset($n['precio'], $n['producto']) && $n['producto'] !== ''));
    }

    public static function productoParaPrecio(float $precio): ?string
    {
        foreach (self::niveles() as $n) {
            if (abs((float) $n['precio'] - $precio) < 0.005) {
                return (string) $n['producto'];
            }
        }

        return null;
    }

    /** Datos que la app necesita para vender (claves públicas y productos). */
    public static function paraApp(): ?array
    {
        if (! self::activo()) {
            return null;
        }

        return [
            'ios' => config('services.revenuecat.ios') ?: null,
            'android' => config('services.revenuecat.android') ?: null,
            'niveles' => self::niveles(),
            'planes' => Plan::where('active', true)->whereNotNull('store_product_id')
                ->get(['id', 'store_product_id'])
                ->map(fn ($p) => ['plan_id' => $p->id, 'producto' => $p->store_product_id])->values(),
        ];
    }

    /** Cliente de RevenueCat (el app_user_id es el id del usuario en Laravel). */
    public static function cliente(User|string $usuario): array
    {
        $id = $usuario instanceof User ? (string) $usuario->id : $usuario;
        $r = Http::withToken((string) config('services.revenuecat.secret'))
            ->acceptJson()->timeout(12)
            ->get(rtrim((string) config('services.revenuecat.api'), '/').'/subscribers/'.rawurlencode($id));

        if (! $r->successful()) {
            throw new RuntimeException('RevenueCat respondió '.$r->status());
        }

        return (array) $r->json('subscriber', []);
    }

    /**
     * Entrega una canción comprada en la tienda. Devuelve el pedido creado
     * (o el existente si esa transacción ya se había canjeado para esa canción).
     *
     * @throws RuntimeException con un mensaje para el cliente
     */
    public static function canjearCancion(User $user, Track $track, ?string $transaccion, string $plataforma): Order
    {
        $producto = self::productoParaPrecio((float) $track->price);
        if (! $producto) {
            throw new RuntimeException(__('movil.api.iap_sin_producto'));
        }

        $compras = (array) (self::cliente($user)['non_subscriptions'][$producto] ?? []);
        $usadas = Order::whereNotNull('store_transaction_id')
            ->whereIn('store_transaction_id', array_filter(array_map(fn ($c) => $c['store_transaction_id'] ?? $c['id'] ?? null, $compras)))
            ->get()->keyBy('store_transaction_id');

        // Primero la transacción que dice la app; si no coincide, la compra más reciente sin usar.
        $elegida = null;
        foreach ($compras as $c) {
            $tid = $c['store_transaction_id'] ?? $c['id'] ?? null;
            if ($tid && $transaccion && in_array($transaccion, [$c['store_transaction_id'] ?? null, $c['id'] ?? null], true)) {
                if ($usadas->has($tid)) {
                    $pedido = $usadas[$tid];
                    if ($pedido->user_id === $user->id && $pedido->items()->where('track_id', $track->id)->exists()) {
                        return $pedido; // la app repitió el canje: no pasa nada
                    }
                    throw new RuntimeException(__('movil.api.iap_ya_usada'));
                }
                $elegida = $c;
                break;
            }
        }
        if (! $elegida) {
            $libres = array_filter($compras, fn ($c) => ($tid = $c['store_transaction_id'] ?? $c['id'] ?? null) && ! $usadas->has($tid));
            usort($libres, fn ($a, $b) => strcmp((string) ($b['purchase_date'] ?? ''), (string) ($a['purchase_date'] ?? '')));
            $elegida = $libres[0] ?? null;
        }
        if (! $elegida) {
            throw new RuntimeException(__('movil.api.iap_no_encontrada'));
        }

        $tid = (string) ($elegida['store_transaction_id'] ?? $elegida['id']);
        $tienda = self::nombreTienda($elegida['store'] ?? $plataforma);
        $precio = (float) $track->price;

        $pedido = Order::create([
            'user_id' => $user->id,
            'status' => 'paid',
            'subtotal' => $precio,
            'tax_pct' => 0,
            'tax_amount' => 0,
            'total' => $precio,
            'currency' => 'usd',
            'payment_method' => $tienda['clave'],
            'payment_title' => $tienda['titulo'].(! empty($elegida['is_sandbox']) ? ' (sandbox)' : ''),
            'store_transaction_id' => $tid,
            'customer_name' => $user->name,
            'customer_email' => $user->email,
            'paid_at' => now(),
        ]);
        $pedido->items()->create(['track_id' => $track->id, 'name' => $track->title, 'price' => $precio, 'quantity' => 1]);

        return $pedido;
    }

    /** Aplica al usuario las suscripciones vigentes que tenga en la tienda. */
    public static function sincronizarPlan(User $user, ?array $cliente = null): ?Plan
    {
        $cliente ??= self::cliente($user);
        $planes = Plan::whereNotNull('store_product_id')->get()->keyBy('store_product_id');

        $mejor = null;
        $vence = null;
        foreach ((array) ($cliente['subscriptions'] ?? []) as $producto => $sub) {
            $plan = $planes[$producto] ?? null;
            $fin = isset($sub['expires_date']) ? Carbon::parse($sub['expires_date']) : null;
            if ($plan && $fin && $fin->isFuture() && (! $vence || $fin->gt($vence))) {
                $mejor = $plan;
                $vence = $fin;
            }
        }

        if ($mejor) {
            $user->update(['plan_id' => $mejor->id, 'plan_expires_at' => $vence]);
        }

        return $mejor;
    }

    /** Registra en Pedidos un cobro de suscripción de la tienda (una vez por transacción). */
    public static function registrarCobroPlan(User $user, Plan $plan, string $transaccion, float $precio, string $tienda, bool $sandbox): void
    {
        try {
            $t = self::nombreTienda($tienda);
            Order::firstOrCreate(['store_transaction_id' => $transaccion], [
                'user_id' => $user->id,
                'plan_id' => $plan->id,
                'plan_months' => 1,
                'status' => 'paid',
                'subtotal' => $precio,
                'tax_pct' => 0,
                'tax_amount' => 0,
                'total' => $precio,
                'currency' => 'usd',
                'payment_method' => $t['clave'],
                'payment_title' => $t['titulo'].($sandbox ? ' (sandbox)' : ''),
                'customer_name' => $user->name,
                'customer_email' => $user->email,
                'paid_at' => now(),
            ]);
        } catch (Throwable) {
            // Si dos avisos llegan a la vez, el índice único evita duplicados.
        }
    }

    /** @return array{clave: string, titulo: string} */
    private static function nombreTienda(string $tienda): array
    {
        return str_contains(strtolower($tienda), 'play') || strtolower($tienda) === 'android'
            ? ['clave' => 'google', 'titulo' => 'Google Play']
            : ['clave' => 'apple', 'titulo' => 'App Store'];
    }
}
