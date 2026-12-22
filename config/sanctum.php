<?php

/*
| Parámetros de Laravel Sanctum externalizados en el archivo .env.
| Las demás opciones de Sanctum conservan los valores por defecto del paquete
| (Laravel combina este archivo con la configuración del paquete).
*/

$expiracion = env('SANCTUM_EXPIRATION');

return [
    // Minutos de validez de los tokens Bearer (null = sin vencimiento)
    'expiration' => ($expiracion === null || $expiracion === '') ? null : (int) $expiracion,

    // Prefijo de los tokens: facilita que los escáneres de secretos los detecten si se filtran
    'token_prefix' => env('SANCTUM_TOKEN_PREFIX', ''),
];
