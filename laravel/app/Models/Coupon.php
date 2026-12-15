<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Bono de descuento.
 *
 *  type:       porcentaje (X % menos) · monto (US$ X menos) · precio (cada
 *              canción a US$ X; en planes, US$ X por mes)
 *  applies_to: todo · canciones · planes
 *  audience:   publico (cualquiera con cuenta) · clientes (quienes ya
 *              compraron o se suscribieron) · especificos (los elegidos)
 */
class Coupon extends Model
{
    public const TIPOS = [
        'porcentaje' => 'Porcentaje de descuento',
        'monto'      => 'Monto fijo de descuento (US$)',
        'precio'     => 'Precio fijo (US$ por canción o por mes de plan)',
    ];

    public const APLICA = [
        'todo'      => 'Canciones y planes',
        'canciones' => 'Solo compra de canciones',
        'planes'    => 'Solo planes de membresía',
    ];

    public const AUDIENCIA = [
        'publico'     => 'Todo el público',
        'clientes'    => 'Solo clientes (quienes ya compraron o se suscribieron)',
        'especificos' => 'Clientes específicos',
    ];

    protected $fillable = [
        'code', 'description', 'type', 'value', 'applies_to', 'audience',
        'min_amount', 'max_uses', 'max_uses_per_user', 'starts_at', 'expires_at', 'active',
    ];

    protected function casts(): array
    {
        return [
            'value'      => 'decimal:2',
            'min_amount' => 'decimal:2',
            'starts_at'  => 'datetime',
            'expires_at' => 'datetime',
            'active'     => 'boolean',
        ];
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /** Normaliza un código: mayúsculas, sin espacios. */
    public static function normalizar(?string $codigo): string
    {
        return Str::upper(preg_replace('/\s+/', '', (string) $codigo));
    }

    public static function buscar(?string $codigo): ?self
    {
        $codigo = self::normalizar($codigo);

        return $codigo === '' ? null : self::where('code', $codigo)->first();
    }

    /** Código aleatorio legible (sin 0/O ni 1/I). */
    public static function generarCodigo(string $prefijo = ''): string
    {
        $prefijo = self::normalizar($prefijo);
        do {
            $azar = '';
            for ($i = 0; $i < 6; $i++) {
                $azar .= 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'[random_int(0, 31)];
            }
            $codigo = ($prefijo !== '' ? $prefijo . '-' : '') . $azar;
        } while (self::where('code', $codigo)->exists());

        return $codigo;
    }

    /** Usos confirmados (pedidos pagados con este bono). */
    public function usos(?User $user = null): int
    {
        $q = $this->orders()->where('status', 'paid');
        if ($user) {
            $q->where('user_id', $user->id);
        }

        return $q->count();
    }

    /** ¿La persona ya compró o se suscribió alguna vez? */
    public static function esCliente(User $user): bool
    {
        return $user->orders()->where('status', 'paid')->exists() || $user->plan_id !== null;
    }

    /** Estado legible para el administrador. */
    public function estado(): string
    {
        if (! $this->active) {
            return 'inactivo';
        }
        if ($this->starts_at && $this->starts_at->isFuture()) {
            return 'programado';
        }
        if ($this->expires_at && $this->expires_at->isPast()) {
            return 'vencido';
        }
        if ($this->max_uses && $this->usos() >= $this->max_uses) {
            return 'agotado';
        }

        return 'activo';
    }

    /** "20 %", "US$ 5.00 menos", "US$ 0.99 c/u". */
    public function resumen(): string
    {
        $v = (float) $this->value;

        return match ($this->type) {
            'porcentaje' => rtrim(rtrim(number_format($v, 2), '0'), '.') . '% ' . __('messages.bono_off'),
            'monto'      => '$' . number_format($v, 2) . ' ' . __('messages.bono_off'),
            default      => __('messages.bono_price') . ': $' . number_format($v, 2) . ' '
                . match ($this->applies_to) {
                    'canciones' => __('messages.bono_each_song'),
                    'planes'    => __('messages.bono_per_month'),
                    default     => __('messages.bono_each_song') . ' / ' . __('messages.bono_per_month'),
                },
        };
    }

    /**
     * Motivo por el que el bono no sirve para esta compra, o null si sirve.
     *
     * @param  string  $contexto  canciones | planes
     */
    public function problema(User $user, string $contexto, float $subtotal): ?string
    {
        if (! $this->active) {
            return __('messages.bono_invalid');
        }
        if ($this->starts_at && $this->starts_at->isFuture()) {
            return __('messages.bono_not_started');
        }
        if ($this->expires_at && $this->expires_at->isPast()) {
            return __('messages.bono_expired');
        }
        if ($this->applies_to !== 'todo' && $this->applies_to !== $contexto) {
            return __($this->applies_to === 'planes' ? 'messages.bono_not_songs' : 'messages.bono_not_plans');
        }
        if ($this->audience === 'clientes' && ! self::esCliente($user)) {
            return __('messages.bono_only_customers');
        }
        if ($this->audience === 'especificos' && ! $this->users()->whereKey($user->id)->exists()) {
            return __('messages.bono_not_yours');
        }
        if ($this->max_uses && $this->usos() >= $this->max_uses) {
            return __('messages.bono_used_up');
        }
        if ($this->max_uses_per_user && $this->usos($user) >= $this->max_uses_per_user) {
            return __('messages.bono_already_used');
        }
        if ($this->min_amount && $subtotal < (float) $this->min_amount) {
            return __('messages.bono_min', ['amount' => number_format((float) $this->min_amount, 2)]);
        }

        return null;
    }

    /**
     * Descuento en dinero.
     *
     * @param  array<int, array{0: float, 1: int}>  $unidades  [precio, cantidad]
     *                                                         (cada canción, o el plan × meses)
     */
    public function descuento(float $subtotal, array $unidades): float
    {
        $v = (float) $this->value;
        $d = match ($this->type) {
            'porcentaje' => $subtotal * min(100, $v) / 100,
            'monto'      => $v,
            default      => array_sum(array_map(fn ($u) => max(0, (float) $u[0] - $v) * (int) $u[1], $unidades)),
        };

        return round(max(0, min($subtotal, $d)), 2);
    }

    /**
     * Resuelve el bono de una compra: [bono, descuento, error].
     * Sin código devuelve [null, 0, null].
     */
    public static function resolver(?string $codigo, User $user, string $contexto, float $subtotal, array $unidades): array
    {
        if (self::normalizar($codigo) === '') {
            return [null, 0.0, null];
        }
        $bono = self::buscar($codigo);
        if (! $bono) {
            return [null, 0.0, __('messages.bono_invalid')];
        }
        if ($error = $bono->problema($user, $contexto, $subtotal)) {
            return [null, 0.0, $error];
        }

        return [$bono, $bono->descuento($subtotal, $unidades), null];
    }

    /**
     * Bonos que la persona puede usar y que se le muestran en "Mi cuenta":
     * los asignados a ella y, si ya es cliente, los exclusivos para clientes.
     * (Los bonos para todo el público son promociones que se comparten aparte.)
     */
    public static function disponiblesPara(User $user)
    {
        $cliente = self::esCliente($user);

        return self::where('active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->where(function ($q) use ($user, $cliente) {
                $q->where(fn ($q) => $q->where('audience', 'especificos')->whereHas('users', fn ($u) => $u->whereKey($user->id)));
                if ($cliente) {
                    $q->orWhere('audience', 'clientes');
                }
            })
            ->latest()->get()
            ->filter(fn (self $b) => ! ($b->max_uses && $b->usos() >= $b->max_uses)
                && ! ($b->max_uses_per_user && $b->usos($user) >= $b->max_uses_per_user))
            ->values();
    }

    /** Datos para calcular el descuento en el navegador (checkout de planes). */
    public function paraJs(): array
    {
        return ['tipo' => $this->type, 'valor' => (float) $this->value, 'minimo' => (float) ($this->min_amount ?? 0)];
    }
}
