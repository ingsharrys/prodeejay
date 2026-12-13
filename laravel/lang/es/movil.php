<?php

/*
 * Textos de la app móvil (español).
 * Se editan desde Administración → Idiomas y textos; este archivo es el original.
 * La app trae una copia: php artisan textos:exportar-app <ruta a src/i18n>
 */

return [

    // Pestañas
    'tab.inicio' => 'Inicio',
    'tab.buscar' => 'Buscar',
    'tab.djs' => 'DJs',
    'tab.mi_musica' => 'Mi música',
    'tab.carrito' => 'Carrito',

    // General
    'general.cargando_mas' => 'Cargando más...',
    'general.cancelar' => 'Cancelar',
    'general.cerrar' => 'Cerrar',
    'general.nombre' => 'Nombre',
    'general.correo' => 'Correo',
    'general.contrasena' => 'Contraseña',
    'general.impuesto_metodo' => '(+{pct}% impuesto)',
    'general.mes' => 'mes',
    'general.meses' => 'meses',
    'general.tracks' => '{n} tracks',
    'general.sin_conexion' => 'No hay conexión con el servidor. Revisa tu internet.',

    // Cabecera
    'cabecera.mi_cuenta' => 'Mi cuenta',
    'cabecera.iniciar_sesion' => 'Iniciar sesión',

    // Inicio
    'inicio.buenos_dias' => 'Buenos días',
    'inicio.buenas_tardes' => 'Buenas tardes',
    'inicio.buenas_noches' => 'Buenas noches',
    'inicio.ultimos' => 'Últimos lanzamientos',
    'inicio.nuestros_djs' => 'Nuestros DJs',
    'inicio.videos' => 'Video remixes',
    'inicio.hazte_miembro' => 'Hazte miembro',
    'inicio.hazte_miembro_texto' => 'Suscríbete y descarga música todos los meses al mejor precio.',

    // Buscar
    'buscar.titulo' => 'Buscar',
    'buscar.placeholder' => '¿Qué quieres escuchar?',
    'buscar.todo' => 'Todo',
    'buscar.audio' => 'Audio',
    'buscar.packs' => 'Packs',
    'buscar.sets' => 'Sets',
    'buscar.videos' => 'Videos',
    'buscar.explorar_genero' => 'Explorar por género',
    'buscar.sin_resultados' => 'Sin resultados.',

    // DJs
    'djs.titulo' => 'DJs',
    'dj.canciones_disponibles' => '{n} canciones disponibles',

    // Canciones
    'track.video' => 'Video',
    'track.bajar' => 'Bajar',
    'track.sin_preview' => 'Esta canción no tiene preview.',

    // Botón de compra
    'compra.en_mi_musica' => 'En Mi música',
    'compra.en_carrito' => 'En el carrito',
    'compra.agregar_plan' => 'Agregar con mi plan ({n})',
    'compra.plan_corto' => 'Plan',
    'compra.agregado_carrito' => '"{titulo}" se agregó al carrito.',
    'compra.agregado_al_entrar' => '"{titulo}" se agregó a tu carrito.',
    'compra.agregado_mi_musica' => '"{titulo}" está en Mi música.',
    'compra.no_se_pudo_agregar' => 'No se pudo agregar.',
    'compra.no_se_pudo_descargar' => 'No se pudo descargar.',

    // Modal: crea tu cuenta
    'cuenta_modal.titulo' => 'Crea tu cuenta para comprar',
    'cuenta_modal.te_espera' => 'te espera: al entrar se agrega a tu carrito.',
    'cuenta_modal.generico' => 'Compra, descarga y escucha tu música completa desde la app.',
    'cuenta_modal.crear' => 'Crear cuenta gratis',
    'cuenta_modal.entrar' => 'Ya tengo cuenta · Iniciar sesión',
    'cuenta_modal.google' => 'También puedes continuar con Google en la siguiente pantalla.',

    // Reproductor
    'player.preview' => 'Preview',
    'player.completa' => 'Completa',
    'player.cancion_completa' => 'Canción completa',
    'player.video_completo' => 'Video completo',
    'player.abrir_navegador' => 'Abrir en el navegador',
    'player.video_no_reproducible' => 'Este video no se puede reproducir dentro de la app.',
    'player.cerrar_video' => 'Cerrar video',
    'player.anterior' => 'Anterior',
    'player.siguiente' => 'Siguiente',
    'player.reproducir' => 'Reproducir',
    'player.pausar' => 'Pausar',
    'player.detener' => 'Detener',
    'player.es_zip' => 'Este archivo es para descargar (ZIP). Usa el botón de descarga.',
    'player.no_se_pudo' => 'No se pudo reproducir.',

    // Mi música
    'bib.titulo' => 'Mi música',
    'bib.anon_titulo' => 'Tu música, siempre contigo',
    'bib.anon_texto' => 'Inicia sesión para escuchar completas las canciones que compres y las de tu suscripción.',
    'bib.iniciar_sesion' => 'Iniciar sesión',
    'bib.plan' => 'Plan {nombre}',
    'bib.quedan' => 'Te quedan {n} de {total} canciones este mes',
    'bib.vence' => 'vence {fecha}',
    'bib.agregar' => 'Agregar',
    'bib.suscribete' => 'Suscríbete',
    'bib.suscribete_texto' => 'Agrega canciones cada mes con tu plan y escúchalas completas aquí.',
    'bib.vacia_titulo' => 'Aún no tienes canciones',
    'bib.vacia_plan' => 'Busca una canción y toca "Agregar con mi plan" para tenerla aquí.',
    'bib.vacia_sin_plan' => 'Las canciones que compres aparecerán aquí para escucharlas completas.',
    'bib.explorar' => 'Explorar música',
    'bib.reproducir_todo' => 'Reproducir todo',
    'bib.aleatorio' => 'Aleatorio',
    'bib.total' => '{n} canciones',
    'bib.buscar' => 'Buscar en Mi música',
    'bib.comprada' => 'Comprada',
    'bib.suscripcion' => 'Suscripción',
    'bib.descargar' => 'Descargar',

    // Carrito
    'carrito.titulo' => 'Carrito',
    'carrito.vacio' => 'Tu carrito está vacío. Agrega canciones desde Inicio o Buscar.',
    'carrito.facturacion' => 'Datos de facturación',
    'carrito.telefono' => 'Teléfono',
    'carrito.pais' => 'País',
    'carrito.metodo' => 'Método de pago',
    'carrito.subtotal' => 'Subtotal',
    'carrito.impuesto' => 'Impuesto',
    'carrito.total' => 'Total',
    'carrito.abriendo' => 'Abriendo pago...',
    'carrito.pagar' => 'Pagar ahora',
    'carrito.sin_pagos' => 'Los pagos en línea aún no están configurados.',
    'carrito.abierto_navegador' => 'El pago se abrió en el navegador seguro. Cuando termines, vuelve aquí y verifica.',
    'carrito.verificar' => 'Ya pagué — verificar mi pago',
    'carrito.completa_datos' => 'Completa todos los datos de facturación: nombre, correo, teléfono y país.',
    'carrito.confirmado' => '¡Pago confirmado! Tu música ya está en "Mi música": escúchala completa o descárgala.',
    'carrito.no_confirmado' => 'El pago aún no se confirma. Si ya pagaste, espera unos segundos y vuelve a verificar.',

    // Planes
    'planes.titulo' => 'Planes',
    'planes.intro' => 'Suscríbete y descarga música todos los meses. El plan se activa al confirmarse el pago.',
    'planes.gratis' => 'Gratis',
    'planes.por_mes' => 'por mes',
    'planes.descargas_mes' => '{n} descargas al mes',
    'planes.periodo' => 'Periodo:',
    'planes.procesando' => 'Procesando...',
    'planes.pagar_activar' => 'Pagar y activar',
    'planes.activar_gratis' => 'Activar gratis',
    'planes.suscribirme' => 'Suscribirme',
    'planes.activo_hasta' => '¡Listo! Tu plan quedó activo hasta {fecha}.',
    'planes.completa_pago' => 'Completa el pago en el navegador y revisa tu plan en Mi música.',

    // Cuenta
    'cuenta.titulo' => 'Mi cuenta',
    'cuenta.entrar' => 'Entrar',
    'cuenta.crear' => 'Crear cuenta',
    'cuenta.un_momento' => 'Un momento...',
    'cuenta.crear_mi_cuenta' => 'Crear mi cuenta',
    'cuenta.o' => 'o',
    'cuenta.google' => 'Continuar con Google',
    'cuenta.registro_texto' => 'Con tu cuenta puedes comprar música, suscribirte y descargar.',
    'cuenta.hola' => '¡Hola, {nombre}!',
    'cuenta.google_sin_credenciales' => 'Google no devolvió credenciales. Intenta de nuevo.',
    'cuenta.google_error' => 'No se pudo iniciar con Google.',
    'cuenta.mi_suscripcion' => 'Mi suscripción',
    'cuenta.quedan_descargas' => 'quedan {n} de {total} descargas',
    'cuenta.vigente_hasta' => 'Vigente hasta {fecha}',
    'cuenta.sin_suscripcion' => 'Sin suscripción activa.',
    'cuenta.ver_planes' => 'Ver planes',
    'cuenta.renovar' => 'Renovar / cambiar plan',
    'cuenta.mis_compras' => 'Mis compras',
    'cuenta.sin_compras' => 'Aún no tienes compras.',
    'cuenta.suscripcion' => 'Suscripción',
    'cuenta.cerrar_sesion' => 'Cerrar sesión',
    'cuenta.ajustes' => 'Ajustes',
    'cuenta.idioma' => 'Idioma',
    'cuenta.url_servidor' => 'URL del servidor',
    'cuenta.guardar_servidor' => 'Guardar servidor',
    'cuenta.servidor_guardado' => 'Servidor guardado. Cierra y abre la app.',

    // Métodos de pago
    'pago.square' => 'Tarjeta (Square)',
    'pago.paypal' => 'PayPal',
    'pago.stripe' => 'Stripe',

    // Mensajes del servidor
    'api.pagos_no_configurados' => 'Los pagos en línea no están configurados todavía.',
    'api.no_disponibles' => 'Las canciones seleccionadas ya no están disponibles.',
    'api.pago_no_iniciado' => 'No se pudo iniciar el pago. Intenta de nuevo.',
    'api.metodo_invalido' => 'Elige un método de pago válido.',
    'api.archivo_no_disponible' => 'Este archivo no está disponible.',
    'api.necesitas_comprar' => 'Necesitas comprar la canción o tener una suscripción activa.',
    'api.limite_descargas' => 'Alcanzaste el límite de descargas de tu plan este mes.',
    'api.escuchar_requiere' => 'Compra esta canción o agrégala con tu suscripción para escucharla completa.',
    'api.credenciales' => 'Correo o contraseña incorrectos.',
    'api.google_no_configurado' => 'El inicio con Google no está configurado todavía.',
    'api.google_no_valida' => 'No pudimos validar tu cuenta de Google. Intenta de nuevo.',
    'api.google_cuenta_invalida' => 'La cuenta de Google no es válida para esta aplicación.',

    // Compras en la app (Apple / Google)
    'iap.comprando' => 'Procesando compra...',
    'iap.error' => 'No se pudo completar la compra.',
    'iap.no_disponible' => 'Esta canción no se puede comprar en la app.',
    'iap.restaurar' => 'Restaurar compras',
    'iap.restaurado' => 'Compras restauradas.',
    'iap.plan_activo' => '¡Listo! Tu plan {nombre} está activo.',
    'iap.plan_pendiente' => 'Tu pago se está confirmando. Tu plan se activará en unos segundos.',
    'iap.renovacion' => 'Se renueva automáticamente cada mes. Puedes cancelar cuando quieras desde los ajustes de tu cuenta de Apple o Google.',
    'iap.terminos' => 'Términos de uso',
    'iap.privacidad' => 'Política de privacidad',
    'iap.por_mes' => '{precio} al mes',
    'api.iap_no_configurado' => 'Las compras en la app no están configuradas todavía.',
    'api.iap_sin_producto' => 'Esta canción no tiene un producto de la tienda para su precio.',
    'api.iap_ya_usada' => 'Esa compra ya se usó.',
    'api.iap_no_encontrada' => 'No encontramos tu compra en la tienda. Intenta de nuevo en unos segundos.',
    'api.iap_error_tienda' => 'No se pudo verificar la compra con la tienda. Intenta de nuevo.',
];
