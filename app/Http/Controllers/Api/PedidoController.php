<?php

namespace App\Http\Controllers\Api;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreOrderRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Models\Payment;
use App\Services\OrderService;
use App\Support\QueryOptimizations;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Resource controller de pedidos ("Diseño de la API RESTful", T4):
 *   POST /pedidos               crear transacción
 *   GET  /pedidos/{id}          leer detalle
 *   PUT  /pedidos/{id}/estado   avanzar el flujo
 *   GET  /pedidos               listar
 * más POST /pedidos/{id}/pago y GET /pedidos/{id}/factura.
 */
class PedidoController extends Controller
{
    public function __construct(private readonly OrderService $orders) {}

    /** Cliente: sus pedidos. Admin: todos los pedidos de SU tienda (filtro ?estado=). */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'estado' => ['nullable', Rule::in(OrderStatus::values())],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.config('pedidos.paginacion.pedidos_maximo')],
        ]);
        $user = $request->user();

        $query = Order::query()
            ->when(! $user->isAdmin(), fn ($q) => $q->where('user_id', $user->id))
            ->when($request->filled('estado'), fn ($q) => $q->where('status', $request->string('estado')))
            ->latest('id');

        if (QueryOptimizations::enabled()) {
            $query->with(['items', 'user:id,name,email', 'successfulPayment'])->withCount('items');
        }

        return OrderResource::collection(
            $query->paginate($request->integer('per_page', config('pedidos.paginacion.pedidos_por_defecto')))->withQueryString()
        );
    }

    public function store(StoreOrderRequest $request): JsonResponse
    {
        $order = $this->orders->create($request->user(), $request->lines(), $request->shipping(), $request->validated('notes'));

        return (new OrderResource($this->loadDetail($order)))->response()->setStatusCode(201);
    }

    public function show(Order $order): OrderResource
    {
        $this->authorize('view', $order);

        return new OrderResource($this->loadDetail($order));
    }

    /** PUT /pedidos/{id}/estado  {"estado": "procesando" | "enviado" | "cancelado", "comentario": "..."} */
    public function updateStatus(Request $request, Order $order): OrderResource|JsonResponse
    {
        $data = $request->validate([
            'estado' => ['required', Rule::in(OrderStatus::values())],
            'comentario' => ['nullable', 'string', 'max:255'],
        ]);
        $target = OrderStatus::from($data['estado']);
        $user = $request->user();

        if ($target === OrderStatus::Pagado && ! $user->isAdmin()) {
            return response()->json(['message' => 'Para pagar usa POST /pedidos/{id}/pago.'], 422);
        }

        if ($target === OrderStatus::Cancelado) {
            $this->requireAbility($request, 'pedidos:cancelar');
            $this->authorize('cancel', $order);
        } else {
            $this->requireAbility($request, 'pedidos:gestionar');
            $this->authorize('manage', $order);
        }

        $updated = $this->orders->transition($order, $target, $user, $data['comentario'] ?? null);

        return new OrderResource($this->loadDetail($updated));
    }

    /** POST /pedidos/{id}/pago  {"metodo": "tarjeta", "numero_tarjeta": "4111111111111111"} */
    public function pay(Request $request, Order $order): OrderResource
    {
        $this->authorize('pay', $order);
        $data = $request->validate([
            'metodo' => ['required', Rule::in(Payment::METHODS)],
            'numero_tarjeta' => ['required_if:metodo,tarjeta', 'nullable', 'string', 'max:25'],
        ], ['numero_tarjeta.required_if' => 'El número de tarjeta es obligatorio para pagar con tarjeta.']);

        $paid = $this->orders->pay($order, $request->user(), $data['metodo'], $data['numero_tarjeta'] ?? null);

        return new OrderResource($this->loadDetail($paid));
    }

    /** GET /pedidos/{id}/factura — PDF generado por el job GenerarFacturaPdf. */
    public function invoice(Order $order): StreamedResponse|JsonResponse
    {
        $this->authorize('view', $order);

        if (! $order->invoice_path || ! Storage::disk('local')->exists($order->invoice_path)) {
            return response()->json(['message' => 'La factura todavía no está disponible (se genera en segundo plano tras el pago).'], 404);
        }

        return Storage::disk('local')->download($order->invoice_path, "factura-{$order->id}.pdf");
    }

    private function requireAbility(Request $request, string $ability): void
    {
        abort_unless($request->user()->tokenCan($ability), 403, "El token no tiene el alcance {$ability}.");
    }

    private function loadDetail(Order $order): Order
    {
        return $order->load(['items', 'user:id,name,email', 'shippingAddress', 'payments', 'statusHistory.changedBy:id,name']);
    }
}
