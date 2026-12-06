<?php

namespace App\Support;

/**
 * Interruptor de las optimizaciones de consultas (carga anticipada / eager loading).
 *
 * Existe solo para poder medir "antes" y "después" con las mismas condiciones
 * (ver scripts/comparar-optimizacion.ps1). En uso normal debe quedar activado.
 */
final class QueryOptimizations
{
    public static function enabled(): bool
    {
        return (bool) config('pedidos.optimizar_consultas', true);
    }
}
