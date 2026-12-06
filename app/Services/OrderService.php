<?php

namespace App\Services;

use App\Contracts\PaymentGateway;
use App\Enums\OrderStatus;
use App\Exceptions\InsufficientStockException;
use App\Exceptions\InvalidOrderTransitionException;
use App\Exceptions\PaymentRejectedException;
use App\Jobs\GenerarFacturaPdf;
use App\Models\ActivityLog;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Notifications\PedidoActualizado;
use App\Support\Money;
use App\Support\Tenancy\TenantManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reglas de negocio de los pedidos ("El Flujo del Negocio", T4):
 *   recepción → validación de inventario → pago → actualización con Eloquent → notificación asíncrona.
 *
 * Concurrencia: toda operación que toca stock bloquea las filas de productos con
 * SELECT ... FOR UPDATE dentro de una transacción (atomicidad, ACID). Las filas se bloquean
 * siempre en orden ascendente de id para evitar interbloqueos.
 *
 * Multitenant: Product y Order usan el global scope TenantScope y además PostgreSQL aplica RLS,
 * así que un product_id de OTRA tienda se comporta como inexistente (422) y nunca se bloquea.
 *
 * Las dependencias (contexto de tienda y pasarela de pago) las inyecta el Service Container.
 */
class OrderService
{
    public function __construct(
        private readonly TenantManager $tenants,
        private readonly PaymentGateway $gateway,
    ) {}

    /**
     * Crea un pedido "pendiente". El total se calcula con los precios de la base de datos;
     * cualquier precio enviado por el cliente se ignora.
     *
     * @param  list<array{product_id:int|string, quantity:int|string}>  $lines
     * @param  array{recipient:string,address:string,city:string,phone:string}|null  $shipping
     */
    public function create(User $user, array $lines, ?array $shipping = null, ?string $notes = null): Order
    {
        $tenantId = $this->tenants->getOrFail()->id;

        // product_id => [cantidad, índice en la solicitud] (los duplicados ya los rechaza la validación)
        $requested = [];
        foreach (array_values($lines) as $index => $line) {
            $requested[(int) $line['product_id']] = ['quantity' => (int) $line['quantity'], 'index' => $index];
        }
        ksort($requested);

        $order = DB::transaction(function () use ($user, $requested, $shipping, $notes, $tenantId) {
            $products = Product::query()
                ->whereIn('id', array_keys($requested))
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $this->assertProductsAreAvailable($requested, $products);

            $shortages = [];
            foreach ($requested as $productId => $line) {
                $product = $products[$productId];
                if ($product->stock < $line['quantity']) {
                    $shortages[] = [
                        'product_id' => $product->id,
                        'sku' => $product->sku,
                        'name' => $product->name,
                        'requested' => $line['quantity'],
                        'available' => $product->stock,
                    ];
                }
            }

            if ($shortages !== []) {
                // Al lanzar la excepción, DB::transaction hace ROLLBACK de todo.
                throw new InsufficientStockException($shortages);
            }

            $now = now();
            $order = $user->orders()->create([
                'status' => OrderStatus::Pendiente,
                'total' => '0.00',
                'notes' => $notes,
            ]);

            $totalCents = 0;
            $itemRows = [];
            $movementRows = [];

            foreach ($requested as $productId => $line) {
                $product = $products[$productId];
                $quantity = $line['quantity'];
                $unitCents = Money::toCents($product->price);
                $subtotalCents = $unitCents * $quantity;
                $totalCents += $subtotalCents;

                $stockBefore = $product->stock;
                $stockAfter = $stockBefore - $quantity;

                // La fila está bloqueada (FOR UPDATE): nadie más puede cambiar este stock ahora.
                Product::whereKey($productId)->update(['stock' => $stockAfter, 'updated_at' => $now]);

                $itemRows[] = [
                    'order_id' => $order->id,
                    'product_id' => $productId,
                    'product_name' => $product->name,
                    'unit_price' => Money::fromCents($unitCents),
                    'quantity' => $quantity,
                    'subtotal' => Money::fromCents($subtotalCents),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                $movementRows[] = [
                    'tenant_id' => $tenantId,
                    'product_id' => $productId,
                    'order_id' => $order->id,
                    'type' => InventoryMovement::TYPE_SALE,
                    'quantity' => -$quantity,
                    'stock_before' => $stockBefore,
                    'stock_after' => $stockAfter,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            DB::table('order_items')->insert($itemRows);
            DB::table('inventory_movements')->insert($movementRows);

            $order->total = Money::fromCents($totalCents);
            $order->save();

            if ($shipping !== null) {
                $order->shippingAddress()->create($shipping);   // hasOne
            }

            $this->recordStatus($order, null, OrderStatus::Pendiente, $user->id, 'Pedido creado');
            ActivityLog::record($order, 'pedido.creado', "Pedido #{$order->id} creado por {$user->name}", [
                'total' => $order->total,
                'lineas' => count($itemRows),
            ], $user->id);

            return $order;
        });

        $this->notify($order, null, OrderStatus::Pendiente);

        return $order;
    }

    /**
     * Procesa el pago de un pedido pendiente (pendiente → pagado).
     * Un pago rechazado queda registrado y el pedido sigue pendiente.
     */
    public function pay(Order $order, User $by, string $method, ?string $cardNumber = null): Order
    {
        [$locked, $payment] = DB::transaction(function () use ($order, $by, $method, $cardNumber) {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            $this->assertCanTransition($locked, OrderStatus::Pagado);

            $result = $this->gateway->charge($locked, $method, $cardNumber);

            $payment = $locked->payments()->create([
                'method' => $method,
                'amount' => $locked->total,
                'status' => $result->approved ? Payment::APROBADO : Payment::RECHAZADO,
                'reference' => $result->reference,
                'card_last4' => $result->cardLast4,
                'failure_reason' => $result->failureReason,
            ]);

            if (! $result->approved) {
                ActivityLog::record($locked, 'pago.rechazado', "Pago rechazado del pedido #{$locked->id}: {$result->failureReason}", ['referencia' => $result->reference], $by->id);

                return [$locked, $payment];
            }

            $locked->status = OrderStatus::Pagado;
            $locked->paid_at = now();
            $locked->save();

            $this->recordStatus($locked, OrderStatus::Pendiente, OrderStatus::Pagado, $by->id, "Pago {$method} aprobado ({$result->reference})");
            ActivityLog::record($locked, 'pedido.pagado', "Pedido #{$locked->id} pagado con {$method}", ['referencia' => $result->reference, 'monto' => $locked->total], $by->id);

            return [$locked, $payment];
        });

        if ($payment->status === Payment::RECHAZADO) {
            throw new PaymentRejectedException($payment);
        }

        // Tareas en segundo plano (colas): factura PDF y notificación al cliente.
        GenerarFacturaPdf::dispatch($locked->id, $locked->tenant_id)->afterCommit();
        $this->notify($locked, OrderStatus::Pendiente, OrderStatus::Pagado);

        return $locked;
    }

    /**
     * Cancela un pedido pendiente, pagado o en proceso (anulación controlada / rollback):
     * repone el stock UNA sola vez y, si estaba pagado, reembolsa el pago.
     * La garantía de reposición única es triple: bloqueo de la fila del pedido, la marca
     * stock_restored_at y un índice único (order_id, product_id, type) en inventory_movements.
     */
    public function cancel(Order $order, ?User $by = null, ?string $comment = null): Order
    {
        $from = null;
        $locked = DB::transaction(function () use ($order, $by, $comment, &$from) {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            $this->assertCanTransition($locked, OrderStatus::Cancelado);

            if ($locked->stock_restored_at === null) {
                $this->restoreStock($locked);
                $locked->stock_restored_at = now();
            }

            $refunded = $this->refundIfPaid($locked);

            $from = $locked->status;
            $locked->status = OrderStatus::Cancelado;
            $locked->cancelled_at = now();
            $locked->save();

            $detail = $comment ?? 'Pedido cancelado; stock repuesto';
            if ($refunded) {
                $detail .= ' y pago reembolsado';
            }
            $this->recordStatus($locked, $from, OrderStatus::Cancelado, $by?->id, $detail);
            ActivityLog::record($locked, 'pedido.cancelado', "Pedido #{$locked->id} cancelado", ['desde' => $from->value, 'reembolso' => $refunded], $by?->id);

            return $locked;
        });

        $this->notify($locked, $from, OrderStatus::Cancelado);

        return $locked;
    }

    /** Avanza el flujo: pagado → procesando → enviado (solo administradores; lo valida la política). */
    public function transition(Order $order, OrderStatus $target, ?User $by = null, ?string $comment = null): Order
    {
        if ($target === OrderStatus::Cancelado) {
            return $this->cancel($order, $by, $comment);
        }
        if ($target === OrderStatus::Pagado) {
            // El administrador registra un pago en efectivo recibido en tienda.
            return $this->pay($order, $by, 'efectivo');
        }

        $from = null;
        $locked = DB::transaction(function () use ($order, $target, $by, $comment, &$from) {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            $this->assertCanTransition($locked, $target);

            $from = $locked->status;
            $locked->status = $target;
            if ($column = $target->timestampColumn()) {
                $locked->{$column} = now();
            }
            $locked->save();

            $this->recordStatus($locked, $from, $target, $by?->id, $comment);
            ActivityLog::record($locked, 'pedido.'.$target->value, "Pedido #{$locked->id}: {$from->value} → {$target->value}", [], $by?->id);

            return $locked;
        });

        $this->notify($locked, $from, $target);

        return $locked;
    }

    private function refundIfPaid(Order $order): bool
    {
        $payment = $order->payments()->where('status', Payment::APROBADO)->lockForUpdate()->first();
        if ($payment === null || ! $this->gateway->refund($payment)) {
            return false;
        }

        $payment->update(['status' => Payment::REEMBOLSADO, 'refunded_at' => now()]);

        return true;
    }

    private function restoreStock(Order $order): void
    {
        $items = DB::table('order_items')
            ->where('order_id', $order->id)
            ->orderBy('product_id')
            ->get(['product_id', 'quantity']);

        $products = Product::query()
            ->whereIn('id', $items->pluck('product_id'))
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id', 'stock'])
            ->keyBy('id');

        $now = now();
        $movementRows = [];

        foreach ($items as $item) {
            $product = $products[$item->product_id];
            $stockBefore = $product->stock;
            $stockAfter = $stockBefore + $item->quantity;

            Product::whereKey($product->id)->update(['stock' => $stockAfter, 'updated_at' => $now]);
            $product->stock = $stockAfter; // por si el mismo producto aparece de nuevo

            $movementRows[] = [
                'tenant_id' => $order->tenant_id,
                'product_id' => $product->id,
                'order_id' => $order->id,
                'type' => InventoryMovement::TYPE_RESTOCK,
                'quantity' => $item->quantity,
                'stock_before' => $stockBefore,
                'stock_after' => $stockAfter,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($movementRows !== []) {
            DB::table('inventory_movements')->insert($movementRows);
        }
    }

    private function recordStatus(Order $order, ?OrderStatus $from, OrderStatus $to, ?int $userId, ?string $comment): void
    {
        $order->statusHistory()->create([
            'from_status' => $from,
            'to_status' => $to,
            'changed_by' => $userId,
            'comment' => $comment,
        ]);
    }

    /** Notificación asíncrona al cliente (cola). Se envía solo si la transacción se confirmó. */
    private function notify(Order $order, ?OrderStatus $from, OrderStatus $to): void
    {
        $customer = User::query()->find($order->user_id);
        $customer?->notify(new PedidoActualizado($order->id, $this->tenants->getOrFail()->slug, $from?->value, $to->value, (string) $order->total));
    }

    private function assertCanTransition(Order $order, OrderStatus $target): void
    {
        if (! $order->status->canTransitionTo($target)) {
            throw new InvalidOrderTransitionException($order->status, $target);
        }
    }

    /**
     * @param  array<int, array{quantity:int, index:int}>  $requested
     * @param  \Illuminate\Support\Collection<int, Product>  $products
     */
    private function assertProductsAreAvailable(array $requested, $products): void
    {
        $errors = [];
        foreach ($requested as $productId => $line) {
            $product = $products->get($productId);
            $key = "items.{$line['index']}.product_id";

            if ($product === null) {
                $errors[$key] = "El producto {$productId} no existe.";
            } elseif (! $product->active) {
                $errors[$key] = "El producto {$product->sku} no está disponible para la venta.";
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
