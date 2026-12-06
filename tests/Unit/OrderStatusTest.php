<?php

namespace Tests\Unit;

use App\Enums\OrderStatus as S;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Matriz completa de la máquina de estados (5 × 5 = 25 combinaciones). */
class OrderStatusTest extends TestCase
{
    public static function transitions(): array
    {
        $allowed = [
            'pendiente' => ['pagado', 'cancelado'],
            'pagado' => ['procesando', 'cancelado'],
            'procesando' => ['enviado', 'cancelado'],
            'enviado' => [],
            'cancelado' => [],
        ];
        $cases = [];
        foreach (S::cases() as $from) {
            foreach (S::cases() as $to) {
                $cases["{$from->value} → {$to->value}"] = [$from, $to, in_array($to->value, $allowed[$from->value], true)];
            }
        }

        return $cases;
    }

    #[DataProvider('transitions')]
    public function test_matriz_de_transiciones(S $from, S $to, bool $allowed): void
    {
        $this->assertSame($allowed, $from->canTransitionTo($to));
    }

    public function test_estados_finales(): void
    {
        $this->assertTrue(S::Enviado->isFinal());
        $this->assertTrue(S::Cancelado->isFinal());
        $this->assertFalse(S::Pendiente->isFinal());
    }

    public function test_columnas_de_fecha(): void
    {
        $this->assertSame('paid_at', S::Pagado->timestampColumn());
        $this->assertSame('processing_at', S::Procesando->timestampColumn());
        $this->assertNull(S::Pendiente->timestampColumn());
    }
}
