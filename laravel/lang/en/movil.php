<?php

/*
 * Textos de la app móvil (inglés).
 * Se editan desde Administración → Idiomas y textos; este archivo es el original.
 * La app trae una copia: php artisan textos:exportar-app <ruta a src/i18n>
 */

return [

    // Pestañas
    'tab.inicio' => 'Home',
    'tab.buscar' => 'Search',
    'tab.djs' => 'DJs',
    'tab.mi_musica' => 'My music',
    'tab.carrito' => 'Cart',

    // General
    'general.cargando_mas' => 'Loading more...',
    'general.cancelar' => 'Cancel',
    'general.cerrar' => 'Close',
    'general.nombre' => 'Name',
    'general.correo' => 'Email',
    'general.contrasena' => 'Password',
    'general.impuesto_metodo' => '(+{pct}% tax)',
    'general.mes' => 'month',
    'general.meses' => 'months',
    'general.tracks' => '{n} tracks',
    'general.sin_conexion' => 'Can\'t reach the server. Check your internet connection.',

    // Cabecera
    'cabecera.mi_cuenta' => 'My account',
    'cabecera.iniciar_sesion' => 'Sign in',

    // Inicio
    'inicio.buenos_dias' => 'Good morning',
    'inicio.buenas_tardes' => 'Good afternoon',
    'inicio.buenas_noches' => 'Good evening',
    'inicio.ultimos' => 'Latest releases',
    'inicio.nuestros_djs' => 'Our DJs',
    'inicio.videos' => 'Video remixes',
    'inicio.hazte_miembro' => 'Become a member',
    'inicio.hazte_miembro_texto' => 'Subscribe and download music every month at the best price.',

    // Buscar
    'buscar.titulo' => 'Search',
    'buscar.placeholder' => 'What do you want to listen to?',
    'buscar.todo' => 'All',
    'buscar.audio' => 'Audio',
    'buscar.packs' => 'Packs',
    'buscar.sets' => 'Sets',
    'buscar.videos' => 'Videos',
    'buscar.explorar_genero' => 'Browse by genre',
    'buscar.sin_resultados' => 'No results.',

    // DJs
    'djs.titulo' => 'DJs',
    'dj.canciones_disponibles' => '{n} songs available',

    // Canciones
    'track.video' => 'Video',
    'track.bajar' => 'Download',
    'track.sin_preview' => 'This song has no preview.',

    // Botón de compra
    'compra.en_mi_musica' => 'In My music',
    'compra.en_carrito' => 'In cart',
    'compra.agregar_plan' => 'Add with my plan ({n})',
    'compra.plan_corto' => 'Plan',
    'compra.agregado_carrito' => '"{titulo}" was added to your cart.',
    'compra.agregado_al_entrar' => '"{titulo}" was added to your cart.',
    'compra.agregado_mi_musica' => '"{titulo}" is now in My music.',
    'compra.no_se_pudo_agregar' => 'Couldn\'t add it.',
    'compra.no_se_pudo_descargar' => 'Couldn\'t download it.',

    // Modal: crea tu cuenta
    'cuenta_modal.titulo' => 'Create your account to buy',
    'cuenta_modal.te_espera' => 'is waiting for you: it goes into your cart when you sign in.',
    'cuenta_modal.generico' => 'Buy, download and listen to your full music in the app.',
    'cuenta_modal.crear' => 'Create a free account',
    'cuenta_modal.entrar' => 'I have an account · Sign in',
    'cuenta_modal.google' => 'You can also continue with Google on the next screen.',

    // Reproductor
    'player.preview' => 'Preview',
    'player.completa' => 'Full',
    'player.cancion_completa' => 'Full song',
    'player.video_completo' => 'Full video',
    'player.abrir_navegador' => 'Open in browser',
    'player.video_no_reproducible' => 'This video can\'t be played inside the app.',
    'player.cerrar_video' => 'Close video',
    'player.anterior' => 'Previous',
    'player.siguiente' => 'Next',
    'player.reproducir' => 'Play',
    'player.pausar' => 'Pause',
    'player.detener' => 'Stop',
    'player.es_zip' => 'This file is a download (ZIP). Use the download button.',
    'player.no_se_pudo' => 'Couldn\'t play it.',

    // Mi música
    'bib.titulo' => 'My music',
    'bib.anon_titulo' => 'Your music, always with you',
    'bib.anon_texto' => 'Sign in to listen in full to the songs you buy and the ones from your subscription.',
    'bib.iniciar_sesion' => 'Sign in',
    'bib.plan' => '{nombre} plan',
    'bib.quedan' => 'You have {n} of {total} songs left this month',
    'bib.vence' => 'expires {fecha}',
    'bib.agregar' => 'Add',
    'bib.suscribete' => 'Subscribe',
    'bib.suscribete_texto' => 'Add songs every month with your plan and listen to them in full here.',
    'bib.vacia_titulo' => 'You don\'t have any songs yet',
    'bib.vacia_plan' => 'Find a song and tap "Add with my plan" to have it here.',
    'bib.vacia_sin_plan' => 'The songs you buy will appear here so you can listen to them in full.',
    'bib.explorar' => 'Explore music',
    'bib.reproducir_todo' => 'Play all',
    'bib.aleatorio' => 'Shuffle',
    'bib.total' => '{n} songs',
    'bib.buscar' => 'Search My music',
    'bib.comprada' => 'Purchased',
    'bib.suscripcion' => 'Subscription',
    'bib.descargar' => 'Download',

    // Carrito
    'carrito.titulo' => 'Cart',
    'carrito.vacio' => 'Your cart is empty. Add songs from Home or Search.',
    'carrito.facturacion' => 'Billing details',
    'carrito.telefono' => 'Phone',
    'carrito.pais' => 'Country',
    'carrito.metodo' => 'Payment method',
    'carrito.subtotal' => 'Subtotal',
    'carrito.impuesto' => 'Tax',
    'carrito.total' => 'Total',
    'carrito.abriendo' => 'Opening payment...',
    'carrito.pagar' => 'Pay now',
    'carrito.sin_pagos' => 'Online payments aren\'t set up yet.',
    'carrito.abierto_navegador' => 'The payment opened in the secure browser. When you\'re done, come back here and verify it.',
    'carrito.verificar' => 'I\'ve paid — verify my payment',
    'carrito.completa_datos' => 'Please fill in all billing details: name, email, phone and country.',
    'carrito.confirmado' => 'Payment confirmed! Your music is now in "My music": listen in full or download it.',
    'carrito.no_confirmado' => 'The payment isn\'t confirmed yet. If you already paid, wait a few seconds and verify again.',

    // Planes
    'planes.titulo' => 'Plans',
    'planes.intro' => 'Subscribe and download music every month. Your plan activates once the payment is confirmed.',
    'planes.gratis' => 'Free',
    'planes.por_mes' => 'per month',
    'planes.descargas_mes' => '{n} downloads per month',
    'planes.periodo' => 'Period:',
    'planes.procesando' => 'Processing...',
    'planes.pagar_activar' => 'Pay and activate',
    'planes.activar_gratis' => 'Activate for free',
    'planes.suscribirme' => 'Subscribe',
    'planes.activo_hasta' => 'Done! Your plan is active until {fecha}.',
    'planes.completa_pago' => 'Complete the payment in the browser and check your plan in My music.',

    // Cuenta
    'cuenta.titulo' => 'My account',
    'cuenta.entrar' => 'Sign in',
    'cuenta.crear' => 'Create account',
    'cuenta.un_momento' => 'One moment...',
    'cuenta.crear_mi_cuenta' => 'Create my account',
    'cuenta.o' => 'or',
    'cuenta.google' => 'Continue with Google',
    'cuenta.registro_texto' => 'With your account you can buy music, subscribe and download.',
    'cuenta.hola' => 'Hi, {nombre}!',
    'cuenta.google_sin_credenciales' => 'Google didn\'t return credentials. Please try again.',
    'cuenta.google_error' => 'Couldn\'t sign in with Google.',
    'cuenta.mi_suscripcion' => 'My subscription',
    'cuenta.quedan_descargas' => '{n} of {total} downloads left',
    'cuenta.vigente_hasta' => 'Valid until {fecha}',
    'cuenta.sin_suscripcion' => 'No active subscription.',
    'cuenta.ver_planes' => 'See plans',
    'cuenta.renovar' => 'Renew / change plan',
    'cuenta.mis_compras' => 'My purchases',
    'cuenta.sin_compras' => 'You don\'t have any purchases yet.',
    'cuenta.suscripcion' => 'Subscription',
    'cuenta.cerrar_sesion' => 'Sign out',
    'cuenta.ajustes' => 'Settings',
    'cuenta.idioma' => 'Language',
    'cuenta.url_servidor' => 'Server URL',
    'cuenta.guardar_servidor' => 'Save server',
    'cuenta.servidor_guardado' => 'Server saved. Close and reopen the app.',

    // Métodos de pago
    'pago.square' => 'Card (Square)',
    'pago.paypal' => 'PayPal',
    'pago.stripe' => 'Stripe',

    // Mensajes del servidor
    'api.pagos_no_configurados' => 'Online payments aren\'t set up yet.',
    'api.no_disponibles' => 'The selected songs are no longer available.',
    'api.pago_no_iniciado' => 'The payment couldn\'t be started. Please try again.',
    'api.metodo_invalido' => 'Choose a valid payment method.',
    'api.archivo_no_disponible' => 'This file isn\'t available.',
    'api.necesitas_comprar' => 'You need to buy the song or have an active subscription.',
    'api.limite_descargas' => 'You\'ve reached your plan\'s download limit for this month.',
    'api.escuchar_requiere' => 'Buy this song or add it with your subscription to listen to it in full.',
    'api.credenciales' => 'Wrong email or password.',
    'api.google_no_configurado' => 'Google sign-in isn\'t set up yet.',
    'api.google_no_valida' => 'We couldn\'t verify your Google account. Please try again.',
    'api.google_cuenta_invalida' => 'This Google account isn\'t valid for this app.',

    // Compras en la app (Apple / Google)
    'iap.comprando' => 'Processing purchase...',
    'iap.error' => 'The purchase couldn\'t be completed.',
    'iap.no_disponible' => 'This song can\'t be purchased in the app.',
    'iap.restaurar' => 'Restore purchases',
    'iap.restaurado' => 'Purchases restored.',
    'iap.plan_activo' => 'Done! Your {nombre} plan is active.',
    'iap.plan_pendiente' => 'Your payment is being confirmed. Your plan will activate in a few seconds.',
    'iap.renovacion' => 'Renews automatically every month. Cancel anytime in your Apple or Google account settings.',
    'iap.terminos' => 'Terms of Use',
    'iap.privacidad' => 'Privacy Policy',
    'iap.por_mes' => '{precio} per month',
    'api.iap_no_configurado' => 'In-app purchases aren\'t set up yet.',
    'api.iap_sin_producto' => 'This song has no store product for its price.',
    'api.iap_ya_usada' => 'That purchase was already used.',
    'api.iap_no_encontrada' => 'We couldn\'t find your purchase in the store. Please try again in a few seconds.',
    'api.iap_error_tienda' => 'Couldn\'t verify the purchase with the store. Please try again.',
];
