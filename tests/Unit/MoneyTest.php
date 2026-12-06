<?php

namespace Tests\Unit;

use App\Support\Money;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_convierte_a_centavos_y_de_vuelta_sin_errores_de_redondeo(): void
    {
        $this->assertSame(1999, Money::toCents('19.99'));
        $this->assertSame(550, Money::toCents('5.5'));
        $this->assertSame(700, Money::toCents('7'));
        $this->assertSame('0.30', Money::fromCents(Money::toCents('0.10') + Money::toCents('0.20')));
        $this->assertSame('56.48', Money::fromCents(1999 * 2 + 550 * 3));
    }
}
