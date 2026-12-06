<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Payment;
use App\Services\OrderService;
use App\Support\Cart\Cart;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\View\View;

/** Pedidos del cliente (vistas "Mis pedidos"). */
class OrderController extends Controller
{
    public function __construct(private readonly OrderService $orders, private readonly Cart $cart) {}

    public function index(Request $request): View
    {
        $orders = $request->user()->orders()
            ->withCount('items')
            ->latest('id')
            ->paginate(10);

        return view('orders.index', compact('orders'));
    }

    public function store(Request $request): RedirectResponse
    {
        if ($this->cart->isEmpty()) {
            return redirect()->route('catalog')->with('error', 'Tu carrito está vacío.');
        }

        $data = $request->validate([
            'recipient' => ['required', 'string', 'max:120'],
            'address' => ['required', 'string', 'max:200'],
            'city' => ['required', 'string', 'max:80'],
            'phone' => ['required', 'string', 'max:30'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $order = $this->orders->create(
            $request->user(),
            $this->cart->toOrderLines(),
            collect($data)->only(['recipient', 'address', 'city', 'phone'])->all(),
            $data['notes'] ?? null,
        );
        $this->cart->clear();

        return redirect()->route('orders.show', $order)->with('success', "Pedido #{$order->id} registrado.");
    }

    public function show(Order $order): View
    {
        $this->authorize('view', $order);
        $order->load(['items', 'shippingAddress', 'payments', 'statusHistory.changedBy:id,name']);

        return view('orders.show', compact('order'));
    }

    public function cancel(Request $request, Order $order): RedirectResponse
    {
        $this->authorize('cancel', $order);
        $cancelled = $this->orders->cancel($order, $request->user(), 'Cancelado por el cliente');
        $refund = $cancelled->paid_at ? ' y el pago fue reembolsado' : '';

        return back()->with('success', "Pedido #{$order->id} cancelado. El stock fue repuesto{$refund}.");
    }

    /** Pago simulado desde la vista del pedido. */
    public function pay(Request $request, Order $order): RedirectResponse
    {
        $this->authorize('pay', $order);
        $data = $request->validate([
            'metodo' => ['required', Rule::in(Payment::METHODS)],
            'numero_tarjeta' => ['required_if:metodo,tarjeta', 'nullable', 'string', 'max:25'],
        ], ['numero_tarjeta.required_if' => 'Escribe el número de tarjeta.']);

        $this->orders->pay($order, $request->user(), $data['metodo'], $data['numero_tarjeta'] ?? null);

        return back()->with('success', "Pago aprobado. La factura se está generando en segundo plano.");
    }

    public function invoice(Order $order): StreamedResponse|RedirectResponse
    {
        $this->authorize('view', $order);

        if (! $order->invoice_path || ! Storage::disk('local')->exists($order->invoice_path)) {
            return back()->with('error', 'La factura todavía se está generando. Intenta en unos segundos.');
        }

        return Storage::disk('local')->download($order->invoice_path, "factura-{$order->id}.pdf");
    }

    /** Notificaciones que la cola envió al usuario (canal database). */
    public function notifications(Request $request): \Illuminate\View\View
    {
        $user = $request->user();
        $notifications = $user->notifications()->reorder()->orderByRaw("(data::jsonb->>'at') desc nulls last")->paginate(15);
        $user->unreadNotifications()->update(['read_at' => now()]);

        return view('orders.notifications', compact('notifications'));
    }
}
