@extends('layouts.app')
@section('title', 'Acceso denegado')
@section('content')
    <div class="card" style="max-width:560px;margin:0 auto">
        <h1>403 · Acceso denegado</h1>
        <p>{{ $exception->getMessage() ?: 'No tienes permiso para ver esta página.' }}</p>
        @auth
            <p class="muted">Sesión iniciada como {{ auth()->user()->email }}.</p>
            @isset($currentTenant)
                <form method="POST" action="{{ route('logout') }}">@csrf<button class="btn" type="submit">Cerrar sesión</button></form>
            @endisset
        @endauth
        <p><a href="{{ route('home') }}">Ir a la lista de tiendas</a></p>
    </div>
@endsection
