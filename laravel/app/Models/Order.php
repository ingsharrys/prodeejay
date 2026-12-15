<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    protected $fillable = [
        'user_id', 'status', 'total', 'currency', 'stripe_session_id',
        'stripe_payment_intent', 'wp_order_id', 'paid_at',
        'payment_method', 'paypal_order_id', 'square_order_id', 'store_transaction_id',
        'customer_name', 'customer_email', 'payment_title',
        'subtotal', 'tax_pct', 'tax_amount', 'customer_phone', 'customer_country', 'customer_address',
        'plan_id', 'plan_months', 'coupon_id', 'coupon_code', 'discount_amount',
    ];

    protected function casts(): array
    {
        return [
            'paid_at' => 'datetime',
            'total'   => 'decimal:2',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    /** ¿Es un pedido de suscripción (y no de compra de canciones)? */
    public function esSuscripcion(): bool
    {
        return $this->plan_id !== null;
    }

    /**
     * Confirma el pago del pedido. Si es una suscripción, activa el plan
     * del usuario sumando los meses pagados a su vencimiento vigente.
     * Es idempotente: un pedido ya pagado no vuelve a aplicar nada.
     */
    public function marcarPagada(array $extra = []): void
    {
        if ($this->status === 'paid') {
            return;
        }

        $this->update($extra + ['status' => 'paid', 'paid_at' => now()]);

        if ($this->plan_id && $this->user) {
            $user = $this->user;
            $base = ($user->plan_id == $this->plan_id && $user->plan_expires_at?->isFuture())
                ? $user->plan_expires_at
                : now();

            $user->update([
                'plan_id'         => $this->plan_id,
                'plan_expires_at' => $base->copy()->addMonths(max(1, (int) $this->plan_months)),
            ]);
        }
    }

    /**
     * Pedidos sin cuenta (compras como invitado en WooCommerce) que tienen el
     * correo de un usuario: se le asignan para que vea su música.
     * Con $user solo se revisan los de ese usuario. Devuelve cuántos se vincularon.
     */
    public static function vincularHuerfanos(?User $user = null): int
    {
        $usuarios = $user ? collect([$user]) : User::query()->get(['id', 'email']);
        $porCorreo = $usuarios->keyBy(fn ($u) => mb_strtolower(trim((string) $u->email)));
        $total = 0;

        static::whereNull('user_id')->whereNotNull('customer_email')
            ->when($user, fn ($q) => $q->whereRaw('LOWER(customer_email) = ?', [mb_strtolower(trim((string) $user->email))]))
            ->chunkById(500, function ($pedidos) use ($porCorreo, &$total) {
                foreach ($pedidos as $pedido) {
                    $u = $porCorreo[mb_strtolower(trim((string) $pedido->customer_email))] ?? null;
                    if ($u) {
                        $pedido->forceFill(['user_id' => $u->id])->saveQuietly();
                        $total++;
                    }
                }
            });

        return $total;
    }
}
