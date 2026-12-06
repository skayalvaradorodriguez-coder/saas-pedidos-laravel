<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Factura pedido #{{ $order->id }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #1f2937; }
        h1 { font-size: 20px; margin: 0; color: {{ $tenant->primary_color }}; }
        .muted { color: #6b7280; }
        table { width: 100%; border-collapse: collapse; margin-top: 14px; }
        th, td { padding: 6px 8px; border-bottom: 1px solid #e5e7eb; text-align: left; }
        th { background: #f3f4f6; }
        .num { text-align: right; }
        .total { font-size: 14px; font-weight: bold; }
        .box { border: 1px solid #e5e7eb; padding: 8px 10px; margin-top: 12px; }
    </style>
</head>
<body>
    <h1>{{ $tenant->name }}</h1>
    <div class="muted">Factura del pedido #{{ $order->id }} · emitida el {{ now()->format('d/m/Y H:i') }}</div>

    <div class="box">
        <strong>Cliente:</strong> {{ $order->user->name }} ({{ $order->user->email }})<br>
        @if ($order->shippingAddress)
            <strong>Envío:</strong> {{ $order->shippingAddress->recipient }}, {{ $order->shippingAddress->address }}, {{ $order->shippingAddress->city }} · {{ $order->shippingAddress->phone }}<br>
        @endif
        @if ($order->successfulPayment)
            <strong>Pago:</strong> {{ $order->successfulPayment->method }}
            @if ($order->successfulPayment->card_last4) (tarjeta **** {{ $order->successfulPayment->card_last4 }}) @endif
            · referencia {{ $order->successfulPayment->reference }}
        @endif
    </div>

    <table>
        <thead><tr><th>Producto</th><th class="num">Precio</th><th class="num">Cant.</th><th class="num">Subtotal</th></tr></thead>
        <tbody>
        @foreach ($order->items as $item)
            <tr><td>{{ $item->product_name }}</td><td class="num">${{ $item->unit_price }}</td><td class="num">{{ $item->quantity }}</td><td class="num">${{ $item->subtotal }}</td></tr>
        @endforeach
        </tbody>
        <tfoot><tr><td colspan="3" class="num total">Total</td><td class="num total">${{ $order->total }}</td></tr></tfoot>
    </table>

    <p class="muted">Documento generado automáticamente por un job en segundo plano (Laravel Queues). Caso práctico SaaS multitenant.</p>
</body>
</html>
