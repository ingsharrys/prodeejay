<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    // Interruptores de métodos de pago (el de Stripe queda apagado
    // hasta que se quiera escalar a suscripciones con tarjeta).
    'payments' => [
        'stripe' => env('PAYMENT_STRIPE', false),
    ],

    // Inicio de sesión con Google (app móvil). IDs de cliente OAuth de
    // Google Cloud Console; el botón se oculta si no están configurados.
    'google' => [
        'web_client_id'     => env('GOOGLE_WEB_CLIENT_ID'),
        'ios_client_id'     => env('GOOGLE_IOS_CLIENT_ID'),
        'android_client_id' => env('GOOGLE_ANDROID_CLIENT_ID'),
    ],

    // Base de datos de WordPress de la que lee `php artisan wp:import`.
    'wordpress' => [
        'host'        => env('WP_DB_HOST', '127.0.0.1'),
        'port'        => env('WP_DB_PORT', '3306'),
        'database'    => env('WP_DB_DATABASE'),
        'username'    => env('WP_DB_USERNAME'),
        'password'    => env('WP_DB_PASSWORD'),
        'prefix'      => env('WP_DB_PREFIX', 'wp_'),
        'uploads_url' => env('WP_UPLOADS_URL', 'https://prodeejayremix.com/wp-content/uploads'),
    ],

    // Porcentajes del reporte de liquidación por DJ.
    'reporte' => [
        'impuesto_pct' => env('REPORTE_IMPUESTO_PCT', 0.3),   // % sobre el neto
        'comision_pct' => env('REPORTE_COMISION_PCT', 30),    // % de la plataforma
    ],

    'square' => [
        'access_token' => env('SQUARE_ACCESS_TOKEN'),
        'location_id' => env('SQUARE_LOCATION_ID'),
        'mode' => env('SQUARE_MODE', 'sandbox'),
    ],

    // Compras dentro de la app (Apple In-App Purchase / Google Play Billing) vía RevenueCat.
    'revenuecat' => [
        'secret' => env('REVENUECAT_SECRET_KEY'),       // sk_... (solo servidor)
        'webhook' => env('REVENUECAT_WEBHOOK_SECRET'),  // valor del encabezado Authorization del webhook
        'ios' => env('REVENUECAT_IOS_KEY'),             // appl_... (pública, va a la app)
        'android' => env('REVENUECAT_ANDROID_KEY'),     // goog_... (pública, va a la app)
        'api' => env('REVENUECAT_API_URL', 'https://api.revenuecat.com/v1'),
    ],

    'paypal' => [
        'client_id' => env('PAYPAL_CLIENT_ID'),
        'secret' => env('PAYPAL_SECRET'),
        'mode' => env('PAYPAL_MODE', 'sandbox'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
