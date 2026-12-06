@extends('layouts.app')
@section('title', 'Finalizar compra')
@section('content')
    <h1>Finalizar compra</h1>
    <div class="grid grid-2">
        <form class="card" method="POST" action="{{ route('orders.store') }}">
            @csrf
            <h2>Dirección de envío</h2>
            <label for="recipient">Destinatario</label>
            <input id="recipient" name="recipient" value="{{ old('recipient', $user->name) }}" required>
            @error('recipient')<div class="error">{{ $message }}</div>@enderror
            <label for="address">Dirección</label>
            <input id="address" name="address" value="{{ old('address') }}" required>
            @error('address')<div class="error">{{ $message }}</div>@enderror
            <div class="form-row">
                <div><label for="city">Ciudad</label><input id="city" name="city" value="{{ old('city') }}" required>@error('city')<div class="error">{{ $message }}</div>@enderror</div>
                <div><label for="phone">Teléfono</label><input id="phone" name="phone" value="{{ old('phone') }}" required>@error('phone')<div class="error">{{ $message }}</div>@enderror</div>
            </div>
            <label for="notes">Notas (opcional)</label>
            <textarea id="notes" name="notes" rows="2">{{ old('notes') }}</textarea>
            <p><button class="btn" type="submit">Confirmar pedido por ${{ $total }}</button></p>
        </form>

        <div class="card">
            <h2>Resumen</h2>
            <table>
                @foreach ($items as $item)
                    <tr><td>{{ $item['quantity'] }} × {{ $item['product']->name }}</td><td class="num">${{ $item['subtotal'] }}</td></tr>
                @endforeach
                <tr><th>Total</th><th class="num">${{ $total }}</th></tr>
            </table>
            <p class="muted">El precio y el stock se vuelven a comprobar al confirmar (con bloqueo de filas en la base de datos).</p>
        </div>
    </div>
@endsection
