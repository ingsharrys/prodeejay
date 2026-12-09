<?php

/*
 * Carpeta de la música en el servidor (la misma /music que usa WordPress).
 *
 * En Hostinger Laravel vive en public_html/nuevo/app/laravel, así que por
 * defecto se busca public_html/music tres carpetas más arriba. Se puede
 * indicar a mano con MUSIC_ROOT y MUSIC_URL en el .env.
 */
return [
    'root' => env('MUSIC_ROOT', dirname(base_path(), 3).'/music'),

    'url' => rtrim(env('MUSIC_URL', 'https://prodeejayremix.com/music'), '/'),

    // Niveles de subcarpetas que se pueden crear (ej. dj/essentialtools/2026/11_25 son 4).
    'profundidad' => (int) env('MUSIC_PROFUNDIDAD', 8),

    // Extensiones permitidas; el contenido real se verifica al subir.
    'tipos' => ['mp3', 'wav', 'aif', 'aiff', 'flac', 'm4a', 'mp4', 'zip'],

    // Tamaño máximo de un archivo completo (se sube por trozos).
    'maximo' => 4 * 1024 * 1024 * 1024,
];
