<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Aritmética de dinero en centavos (enteros) para evitar errores de punto flotante.
 * PostgreSQL guarda los importes como NUMERIC y Laravel los entrega como texto ("19.99").
 */
final class Money
{
    public static function toCents(string|int $amount): int
    {
        $amount = trim((string) $amount);

        if (! preg_match('/^(-)?(\d+)(?:\.(\d{1,}))?$/', $amount, $m)) {
            throw new InvalidArgumentException("Importe inválido: {$amount}");
        }

        $decimals = substr(str_pad($m[3] ?? '', 2, '0'), 0, 2);
        $cents = ((int) $m[2]) * 100 + (int) $decimals;

        return ($m[1] ?? '') === '-' ? -$cents : $cents;
    }

    public static function fromCents(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $abs = abs($cents);

        return sprintf('%s%d.%02d', $sign, intdiv($abs, 100), $abs % 100);
    }
}
