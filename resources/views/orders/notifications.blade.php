@extends('layouts.app')
@section('title', 'Notificaciones')
@section('content')
    <h1>Notificaciones</h1>
    <p class="muted">Las envía un worker de la cola (Laravel Queues) cada vez que uno de tus pedidos cambia de estado.</p>
    <div class="card">
        <table>
            @forelse ($notifications as $n)
                <tr>
                    <td style="width:150px">{{ $n->created_at->format('d/m/Y H:i') }}</td>
                    <td>@include('partials.status', ['status' => \App\Enums\OrderStatus::from($n->data['to'])])</td>
                    <td>{{ $n->data['message'] }}</td>
                    <td><a href="{{ route('orders.show', $n->data['order_id']) }}">Ver pedido</a></td>
                </tr>
            @empty
                <tr><td class="muted">Todavía no tienes notificaciones.</td></tr>
            @endforelse
        </table>
    </div>
    {{ $notifications->links() }}
@endsection
