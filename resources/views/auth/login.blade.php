@extends('layouts.app')
@section('title', 'Ingresar')
@section('content')
    <div class="card" style="max-width:420px;margin:0 auto">
        <h1>Ingresar a {{ $currentTenant->name }}</h1>
        <form method="POST" action="{{ route('login.attempt') }}">
            @csrf
            <label for="email">Email</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus>
            @error('email')<div class="error">{{ $message }}</div>@enderror
            <label for="password">Contraseña</label>
            <input id="password" type="password" name="password" required>
            <label class="checkbox"><input type="checkbox" name="remember" value="1"> Recordarme</label>
            <p><button class="btn" type="submit">Ingresar</button></p>
        </form>
        <p class="muted">¿No tienes cuenta? <a href="{{ route('register') }}">Regístrate en esta tienda</a></p>
        <div class="hint">Cuentas de demostración (contraseña <code>password</code>):<br>
            admin@{{ $currentTenant->slug }}.test (administrador)<br>
            @if ($currentTenant->slug === 'tienda-norte') juan@tienda-norte.test (cliente) @else maria@tienda-sur.test (cliente) @endif
        </div>
    </div>
@endsection
