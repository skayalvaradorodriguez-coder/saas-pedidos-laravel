<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'SaaS Pedidos') · {{ isset($currentTenant) ? $currentTenant->name : 'SaaS Pedidos' }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    @isset($currentTenant)
        {{-- Cada tienda tiene su color (columna tenants.primary_color) --}}
        <style>:root{--primary: {{ $currentTenant->primary_color }};}</style>
    @endisset
</head>
<body>
<header class="topbar">
    <div class="container">
        @isset($currentTenant)
            <a class="brand" href="{{ route('catalog') }}">{{ $currentTenant->name }} <small>plan {{ $currentTenant->plan }}</small></a>
            <a class="nav-link {{ request()->routeIs('catalog', 'products.show') ? 'active' : '' }}" href="{{ route('catalog') }}">Catálogo</a>
            <a class="nav-link {{ request()->routeIs('cart.*', 'checkout') ? 'active' : '' }}" href="{{ route('cart.show') }}">Carrito ({{ $cartCount ?? 0 }})</a>
            @auth
                <a class="nav-link {{ request()->routeIs('orders.*') ? 'active' : '' }}" href="{{ route('orders.index') }}">Mis pedidos</a>
                <a class="nav-link {{ request()->routeIs('notifications') ? 'active' : '' }}" href="{{ route('notifications') }}">Notificaciones{{ ($unreadCount ?? 0) > 0 ? " ({$unreadCount})" : '' }}</a>
                @if (auth()->user()->isAdmin())
                    <a class="nav-link {{ request()->routeIs('admin.*') ? 'active' : '' }}" href="{{ route('admin.dashboard') }}">Administración</a>
                @endif
                <span>{{ auth()->user()->name }}</span>
                <form class="inline" method="POST" action="{{ route('logout') }}">@csrf<button class="linklike" type="submit">Salir</button></form>
            @else
                <a class="nav-link" href="{{ route('login') }}">Ingresar</a>
                <a class="nav-link" href="{{ route('register') }}">Registrarse</a>
            @endauth
        @else
            <a class="brand" href="{{ route('home') }}">SaaS Pedidos <small>multitenant</small></a>
        @endisset
    </div>
</header>

<main class="container">
    @if (session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="alert alert-error">{{ session('error') }}</div>
    @endif

    @yield('content')
</main>

<footer class="footer">
    SaaS Pedidos · Laravel {{ app()->version() }} · PostgreSQL · patrón MVC
    @isset($currentTenant) · tienda <strong>{{ $currentTenant->slug }}</strong> · <a href="{{ route('home') }}">cambiar de tienda</a>@endisset
</footer>
</body>
</html>
