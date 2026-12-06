<?php

namespace App\Enums;

/**
 * Máquina de estados del pedido (diapositiva "Máquina de Estados del Pedido", caso práctico T4).
 *
 *   pendiente ──► pagado ──► procesando ──► enviado
 *       │            │            │
 *       └────────────┴────────────┴──────► cancelado   (anulación controlada: repone stock y reembolsa)
 *
 *   Pendiente : solicitud inicial recibida.
 *   Pagado    : transacción financiera validada.
 *   Procesando: preparación del inventario físico.
 *   Enviado   : entregado al operador logístico (final).
 *   Cancelado : anulación controlada / rollback (final).
 */
enum OrderStatus: string
{
    case Pendiente = 'pendiente';
    case Pagado = 'pagado';
    case Procesando = 'procesando';
    case Enviado = 'enviado';
    case Cancelado = 'cancelado';

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Pendiente => [self::Pagado, self::Cancelado],
            self::Pagado => [self::Procesando, self::Cancelado],
            self::Procesando => [self::Enviado, self::Cancelado],
            self::Enviado, self::Cancelado => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }

    public function isFinal(): bool
    {
        return $this->allowedTransitions() === [];
    }

    /** Columna de fecha que se registra al llegar a este estado. */
    public function timestampColumn(): ?string
    {
        return match ($this) {
            self::Pagado => 'paid_at',
            self::Procesando => 'processing_at',
            self::Enviado => 'shipped_at',
            self::Cancelado => 'cancelled_at',
            self::Pendiente => null,
        };
    }

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function description(): string
    {
        return match ($this) {
            self::Pendiente => 'Solicitud inicial recibida',
            self::Pagado => 'Transacción financiera validada',
            self::Procesando => 'Preparación del inventario físico',
            self::Enviado => 'Entregado al operador logístico',
            self::Cancelado => 'Anulación controlada (rollback)',
        };
    }

    /** Clase CSS del distintivo de estado en las vistas. */
    public function badge(): string
    {
        return match ($this) {
            self::Pendiente => 'badge-amber',
            self::Pagado => 'badge-blue',
            self::Procesando => 'badge-violet',
            self::Enviado => 'badge-green',
            self::Cancelado => 'badge-red',
        };
    }

    /** Texto del botón que lleva a este estado. */
    public function actionLabel(): string
    {
        return match ($this) {
            self::Pagado => 'Registrar pago',
            self::Procesando => 'Procesar',
            self::Enviado => 'Marcar enviado',
            self::Cancelado => 'Cancelar',
            self::Pendiente => 'Pendiente',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $s) => $s->value, self::cases());
    }
}
