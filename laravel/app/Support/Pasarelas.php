<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Credenciales de las pasarelas de pago (Square y PayPal).
 *
 * Se guardan desde el administrador en la tabla settings; las claves secretas
 * van cifradas con APP_KEY y nunca se vuelven a mostrar. Si en el
 * administrador no hay nada, se usa lo que tenga el .env del servidor.
 */
class Pasarelas
{
    /** Clave de setting => [clave de config, ¿secreta?] */
    public const CAMPOS = [
        'pay_square_mode' => ['services.square.mode', false],
        'pay_square_token' => ['services.square.access_token', true],
        'pay_square_location' => ['services.square.location_id', false],
        'pay_paypal_mode' => ['services.paypal.mode', false],
        'pay_paypal_client_id' => ['services.paypal.client_id', false],
        'pay_paypal_secret' => ['services.paypal.secret', true],
        'pay_rc_secret' => ['services.revenuecat.secret', true],
        'pay_rc_webhook' => ['services.revenuecat.webhook', true],
        'pay_rc_ios' => ['services.revenuecat.ios', false],
        'pay_rc_android' => ['services.revenuecat.android', false],
    ];

    /** Copia a config() lo guardado en el administrador (se llama al arrancar). */
    public static function aplicar(): void
    {
        try {
            foreach (self::CAMPOS as $clave => [$config, $secreta]) {
                $valor = self::leer($clave);
                if ($valor !== null && $valor !== '') {
                    config([$config => $valor]);
                }
            }
        } catch (Throwable) {
            // Sin base de datos o sin tabla settings (instalación, migraciones): se queda el .env.
        }
    }

    public static function leer(string $clave): ?string
    {
        $valor = Setting::get($clave);
        if ($valor === null || $valor === '') {
            return null;
        }
        if (! (self::CAMPOS[$clave][1] ?? false)) {
            return (string) $valor;
        }

        try {
            return Crypt::decryptString((string) $valor);
        } catch (Throwable) {
            Log::warning("No se pudo descifrar {$clave}: ¿cambió APP_KEY? Vuelve a guardarla en Administración → Pagos.");

            return null;
        }
    }

    public static function guardar(string $clave, ?string $valor): void
    {
        $valor = trim((string) $valor);
        if ($valor !== '' && (self::CAMPOS[$clave][1] ?? false)) {
            $valor = Crypt::encryptString($valor);
        }
        Setting::set($clave, $valor);
    }

    /** "••••1a2b" para mostrar que hay una clave guardada sin revelarla. */
    public static function oculta(?string $valor): ?string
    {
        if (! $valor) {
            return null;
        }

        return '••••'.substr($valor, -4);
    }
}
