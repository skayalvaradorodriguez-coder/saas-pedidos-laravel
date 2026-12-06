{{-- Detalle compartido por la vista del cliente y la del administrador --}}
<div class="grid grid-2">
    <div class="card">
        <h2>Productos</h2>
        <table>
            <thead><tr><th>Producto</th><th class="num">Precio</th><th class="num">Cant.</th><th class="num">Subtotal</th></tr></thead>
            <tbody>
            @foreach ($order->items as $item)
                <tr><td>{{ $item->product_name }}</td><td class="num">${{ $item->unit_price }}</td><td class="num">{{ $item->quantity }}</td><td class="num">${{ $item->subtotal }}</td></tr>
            @endforeach
            </tbody>
            <tfoot><tr><th colspan="3" class="num">Total</th><th class="num">${{ $order->total }}</th></tr></tfoot>
        </table>
        @if ($order->notes)<p><strong>Notas:</strong> {{ $order->notes }}</p>@endif

        <h2 style="margin-top:18px">Pagos</h2>
        @forelse ($order->payments as $p)
            <p>
                <span class="badge {{ ['aprobado' => 'badge-green', 'rechazado' => 'badge-red', 'reembolsado' => 'badge-gray'][$p->status] }}">{{ $p->status }}</span>
                {{ $p->method }} @if ($p->card_last4) **** {{ $p->card_last4 }} @endif · ${{ $p->amount }}
                <span class="muted">· {{ $p->reference }} · {{ $p->created_at->format('d/m/Y H:i') }}</span>
                @if ($p->failure_reason)<br><span class="error">{{ $p->failure_reason }}</span>@endif
            </p>
        @empty
            <p class="muted">Sin pagos registrados.</p>
        @endforelse

        <h2 style="margin-top:18px">Dirección de envío</h2>
        @if ($order->shippingAddress)
            <p>{{ $order->shippingAddress->recipient }}<br>{{ $order->shippingAddress->address }}, {{ $order->shippingAddress->city }}<br>Tel. {{ $order->shippingAddress->phone }}</p>
        @else
            <p class="muted">Pedido creado por la API sin dirección de envío.</p>
        @endif
    </div>

    <div class="card">
        <h2>Historial de estados</h2>
        <ul class="timeline">
            @foreach ($order->statusHistory as $h)
                <li>
                    @include('partials.status', ['status' => $h->to_status])
                    @if ($h->from_status)<span class="muted">desde {{ $h->from_status->label() }}</span>@endif
                    <div class="muted">{{ $h->created_at?->format('d/m/Y H:i') }} · {{ $h->changedBy?->name ?? 'sistema' }}</div>
                    @if ($h->comment)<div>{{ $h->comment }}</div>@endif
                </li>
            @endforeach
        </ul>
    </div>
</div>
