<p style="display:flex;gap:14px;flex-wrap:wrap">
    <a href="{{ route('admin.dashboard') }}" class="{{ request()->routeIs('admin.dashboard') ? 'btn btn-sm' : '' }}">Resumen</a>
    <a href="{{ route('admin.orders.index') }}" class="{{ request()->routeIs('admin.orders.*') ? 'btn btn-sm' : '' }}">Pedidos</a>
    <a href="{{ route('admin.products.index') }}" class="{{ request()->routeIs('admin.products.*') ? 'btn btn-sm' : '' }}">Productos</a>
</p>
