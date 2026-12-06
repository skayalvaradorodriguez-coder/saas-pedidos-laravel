<?php

namespace App\Notifications;

use App\Enums\OrderStatus;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Notificación asíncrona al cliente cada vez que su pedido cambia de estado.
 * Implementa ShouldQueue: la respuesta HTTP no espera; la envía el worker de la cola
 * (contenedor "queue": php artisan queue:work).
 *   - canal database: aparece en la vista "Notificaciones" del cliente;
 *   - canal mail: correo (en Docker, MAIL_MAILER=log lo escribe en el log del worker).
 */
class PedidoActualizado extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $orderId,
        public readonly string $tenantSlug,
        public readonly ?string $from,
        public readonly string $to,
        public readonly string $total,
    ) {
        // Momento exacto del evento (microsegundos): ordena bien aunque la cola las guarde en el mismo segundo.
        $this->at = now()->format('Y-m-d\TH:i:s.uP');
        $this->afterCommit();
    }

    public string $at;

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function message(): string
    {
        $status = OrderStatus::from($this->to);

        return $this->from === null
            ? "Recibimos tu pedido #{$this->orderId} por \${$this->total}."
            : "Tu pedido #{$this->orderId} pasó a \"{$status->label()}\": {$status->description()}.";
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Pedido #{$this->orderId}: ".OrderStatus::from($this->to)->label())
            ->greeting("Hola, {$notifiable->name}")
            ->line($this->message())
            ->action('Ver mi pedido', url("/{$this->tenantSlug}/mis-pedidos/{$this->orderId}"));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'order_id' => $this->orderId,
            'tenant' => $this->tenantSlug,
            'from' => $this->from,
            'to' => $this->to,
            'total' => $this->total,
            'message' => $this->message(),
            'at' => $this->at,
        ];
    }
}
