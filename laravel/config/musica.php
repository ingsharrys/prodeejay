<?php

/*
 * Carpeta de la música en el servidor (la misma /music que usa WordPress).
 *
 * Por defecto se busca una carpeta "music" en las carpetas superiores a
 * Laravel (en Hostinger: public_html/plataforma/laravel → public_html/music).
 * Se puede indicar a mano con MUSIC_ROOT y MUSIC_URL en el .env.
 */
$musicaAuto = (function (): string {
    $dir = base_path();
    for ($i = 0; $i < 5; $i++) {
        $dir = dirname($dir);
        if (is_dir($dir.'/music')) {
            return $dir.'/music';
        }
    }

    return dirname(base_path(), 2).'/music';
})();

return [
    'root' => env('MUSIC_ROOT', $musicaAuto),

    'url' => rtrim(env('MUSIC_URL', 'https://prodeejayremix.com/music'), '/'),

    // Niveles de subcarpetas que se pueden crear (ej. dj/essentialtools/2026/11_25 son 4).
    'profundidad' => (int) env('MUSIC_PROFUNDIDAD', 8),

    // Extensiones permitidas; el contenido real se verifica al subir.
    'tipos' => ['mp3', 'wav', 'aif', 'aiff', 'flac', 'm4a', 'mp4', 'zip'],

    // Tamaño máximo de un archivo completo (se sube por trozos).
    'maximo' => 4 * 1024 * 1024 * 1024,

    // Previews automáticos (Música → Generar previews): un fragmento del
    // archivo completo, tomado desde el punto indicado (0.35 = al 35 %).
    'preview' => [
        'segundos'     => (int) env('PREVIEW_SEGUNDOS', 60),
        'segundos_wav' => (int) env('PREVIEW_SEGUNDOS_WAV', 30),  // los WAV pesan ~10 MB por minuto
        'inicio'       => (float) env('PREVIEW_INICIO', 0.35),
        'carpeta'      => env('PREVIEW_CARPETA', 'previews-auto'),  // dentro de /music
        // Carpeta "domains" de Hostinger (…/domains/<dominio>/public_html): si los
        // archivos están en otro dominio de la misma cuenta se leen del disco.
        // Se detecta sola; aquí solo hace falta si la detección falla.
        'dominios'     => env('PREVIEW_DOMINIOS'),
    ],
];
