<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    protected $fillable = ['name', 'slug', 'stripe_price_id', 'store_product_id', 'price', 'downloads_per_month', 'active'];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'price'  => 'decimal:2',
        ];
    }

    /**
     * Planes que los clientes pueden comprar: activos y con precio.
     * Un plan de $0 nunca se activa solo: solo el administrador puede
     * asignarlo (Administración → Suscripciones).
     */
    public function scopeVendibles($query)
    {
        return $query->where('active', true)->where('price', '>', 0);
    }

    public function esVendible(): bool
    {
        return $this->active && (float) $this->price > 0;
    }

    /** Suscriptores con este plan asignado y vigente. */
    public function users()
    {
        return $this->hasMany(User::class)
            ->where(function ($q) {
                $q->whereNull('plan_expires_at')->orWhere('plan_expires_at', '>', now());
            });
    }
}
