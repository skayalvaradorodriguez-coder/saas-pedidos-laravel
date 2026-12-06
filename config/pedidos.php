<?php

return [
    /*
    | Carga anticipada de relaciones (evita consultas N+1) y bloqueo de carga diferida
    | en desarrollo. Se puede desactivar con QUERY_OPTIMIZATIONS=false únicamente para
    | medir el sistema "antes" de la optimización.
    */
    'optimizar_consultas' => filter_var(env('QUERY_OPTIMIZATIONS', true), FILTER_VALIDATE_BOOL),

    'paginacion' => [
        'productos_por_defecto' => 15,
        'productos_maximo' => 100,
        'pedidos_por_defecto' => 10,
        'pedidos_maximo' => 50,
    ],

    'pedido' => [
        'max_lineas' => 50,
        'max_cantidad_por_linea' => 1000,
    ],
];
