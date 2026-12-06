@extends('layouts.app')
@section('title', 'Administración')
@section('content')
    <h1>Panel de {{ $tenant->name }}</h1>
    @include('admin._nav')

    <div class="grid grid-4">
        <div class="card"><div class="stat">${{ number_format((float) $totals['collected'], 2) }}</div><div class="stat-label">Cobrado (pagos aprobados) · reembolsado ${{ number_format((float) $totals['refunded'], 2) }} · {{ $totals['rejected_payments'] }} pagos rechazados</div></div>
        <div class="card"><div class="stat">{{ number_format($totals['orders']) }}</div><div class="stat-label">Pedidos</div></div>
        <div class="card"><div class="stat">{{ number_format($totals['units_sold']) }}</div><div class="stat-label">Unidades vendidas (hasManyThrough)</div></div>
        <div class="card"><div class="stat">{{ $totals['customers'] }}</div><div class="stat-label">Clientes · {{ $totals['products'] }} productos</div></div>
    </div>

    <div class="grid grid-2" style="margin-top:16px">
        <div class="card">
            <h2>Pedidos por estado</h2>
            @php $max = max(1, max($byStatus)); @endphp
            <table>
                @foreach ($byStatus as $status => $count)
                    <tr>
                        <td style="width:120px">@include('partials.status', ['status' => \App\Enums\OrderStatus::from($status)])</td>
                        <td><div class="bar" style="width: {{ round($count / $max * 100) }}%"></div></td>
                        <td class="num" style="width:70px"><a href="{{ route('admin.orders.index', ['estado' => $status]) }}">{{ $count }}</a></td>
                    </tr>
                @endforeach
            </table>
        </div>
        <div class="card">
            <h2>Stock bajo (≤ {{ \App\Models\Product::LOW_STOCK }})</h2>
            <table>
                @forelse ($lowStock as $p)
                    <tr><td>{{ $p->sku }}</td><td>{{ $p->name }}</td><td class="num"><span class="badge {{ $p->stock === 0 ? 'badge-red' : 'badge-amber' }}">{{ $p->stock }}</span></td>
                        <td><a href="{{ route('admin.products.edit', $p) }}">Reponer</a></td></tr>
                @empty
                    <tr><td class="muted">Sin productos con stock bajo.</td></tr>
                @endforelse
            </table>
        </div>
        <div class="card">
            <h2>Productos más vendidos</h2>
            <table>
                <thead><tr><th>Producto</th><th class="num">Unidades</th><th class="num">Pedidos</th></tr></thead>
                @foreach ($topProducts as $p)
                    <tr><td>{{ $p->name }} <div class="muted">{{ $p->sku }}</div></td><td class="num">{{ (int) $p->units_sold }}</td><td class="num">{{ $p->orders_count }}</td></tr>
                @endforeach
            </table>
        </div>
        <div class="card">
            <h2>Mejores clientes</h2>
            <table>
                <thead><tr><th>Cliente</th><th class="num">Pedidos</th><th class="num">Comprado</th></tr></thead>
                @foreach ($topCustomers as $u)
                    <tr><td>{{ $u->name }} <div class="muted">{{ $u->email }}</div></td><td class="num">{{ $u->orders_count }}</td><td class="num">${{ number_format((float) $u->orders_sum_total, 2) }}</td></tr>
                @endforeach
            </table>
        </div>
    </div>

    <div class="card" style="margin-top:16px">
        <h2>Actividad reciente (bitácora polimórfica)</h2>
        <table>
            <thead><tr><th>Fecha</th><th>Usuario</th><th>Acción</th><th>Sobre</th><th>Detalle</th></tr></thead>
            @forelse ($activity as $log)
                <tr>
                    <td>{{ $log->created_at?->format('d/m H:i') }}</td>
                    <td>{{ $log->user?->name ?? 'sistema' }}</td>
                    <td><span class="badge badge-gray">{{ $log->action }}</span></td>
                    <td>
                        @if ($log->subject instanceof \App\Models\Order)
                            <a href="{{ route('admin.orders.show', $log->subject) }}">Pedido #{{ $log->subject->id }}</a>
                        @elseif ($log->subject instanceof \App\Models\Product)
                            <a href="{{ route('admin.products.kardex', $log->subject) }}">Producto {{ $log->subject->sku }}</a>
                        @else
                            {{ $log->subject_type }} #{{ $log->subject_id }}
                        @endif
                    </td>
                    <td>{{ $log->description }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="muted">Sin actividad todavía.</td></tr>
            @endforelse
        </table>
    </div>
@endsection
