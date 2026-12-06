<?php

namespace App\Http\Controllers\Web\Admin;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function __construct(private readonly OrderService $orders) {}

    public function index(Request $request): View
    {
        $request->validate([
            'estado' => ['nullable', Rule::in(OrderStatus::values())],
            'cliente' => ['nullable', 'string', 'max:100'],
        ]);

        $orders = Order::query()
            ->with('user:id,name,email')
            ->withCount('items')
            ->when($request->filled('estado'), fn ($q) => $q->where('status', $request->string('estado')))
            // whereHas sobre belongsTo: buscar por nombre o email del cliente.
            ->when($request->filled('cliente'), function ($q) use ($request) {
                $term = '%'.$request->string('cliente').'%';
                $q->whereHas('user', fn ($u) => $u->where('name', 'ilike', $term)->orWhere('email', 'ilike', $term));
            })
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('admin.orders.index', [
            'orders' => $orders,
            'statuses' => OrderStatus::cases(),
            'selected' => $request->string('estado')->toString(),
            'customer' => $request->string('cliente')->toString(),
        ]);
    }

    public function show(Order $order): View
    {
        $order->load([
            'user:id,name,email',
            'items.product:id,sku,stock',
            'payments',
            'shippingAddress',
            'statusHistory.changedBy:id,name',
            'activities' => fn ($q) => $q->with('user:id,name')->latest('id'),
        ]);

        return view('admin.orders.show', compact('order'));
    }

    public function transition(Request $request, Order $order): RedirectResponse
    {
        $this->authorize('manage', $order);
        $data = $request->validate([
            'status' => ['required', Rule::in(OrderStatus::values())],
            'comment' => ['nullable', 'string', 'max:255'],
        ]);

        $target = OrderStatus::from($data['status']);
        $this->orders->transition($order, $target, $request->user(), $data['comment'] ?? null);

        return back()->with('success', "Pedido #{$order->id} → {$target->label()}.");
    }
}
