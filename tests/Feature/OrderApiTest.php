<?php

namespace Tests\Feature;

use App\Jobs\GenerarFacturaPdf;
use App\Models\ActivityLog;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\Payment;
use App\Notifications\PedidoActualizado;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

/** Flujo completo del caso práctico por la API REST: POST/GET /pedidos, PUT /pedidos/{id}/estado, pago. */
class OrderApiTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    private const TARJETA_OK = '4111111111111111';
    private const TARJETA_RECHAZADA = '4000000000000002';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local'); // las facturas PDF no se escriben en el disco real
        $this->setUpTenants();
    }

    private function crear(array $items, array $extra = []): TestResponse
    {
        return $this->postJson('/api/tienda-norte/pedidos', ['items' => $items] + $extra);
    }

    private function estado(int $id, string $estado, ?string $comentario = null): TestResponse
    {
        return $this->putJson("/api/tienda-norte/pedidos/{$id}/estado", array_filter(['estado' => $estado, 'comentario' => $comentario]));
    }

    private function pagar(int $id, string $tarjeta = self::TARJETA_OK): TestResponse
    {
        return $this->postJson("/api/tienda-norte/pedidos/{$id}/pago", ['metodo' => 'tarjeta', 'numero_tarjeta' => $tarjeta]);
    }

    public function test_crea_pedido_descuenta_stock_y_registra_historial(): void
    {
        $juan = $this->client($this->norte);
        $a = $this->product($this->norte, ['price' => '10.50', 'stock' => 5]);
        $b = $this->product($this->norte, ['price' => '2.25', 'stock' => 3]);

        $this->actingAsApi($juan)->crear(
            [['product_id' => $a->id, 'quantity' => 2], ['product_id' => $b->id, 'quantity' => 3]],
            ['shipping' => ['recipient' => 'Juan', 'address' => 'Av. 1', 'city' => 'Quito', 'phone' => '0999']]
        )->assertCreated()
            ->assertJsonPath('data.status', 'pendiente')
            ->assertJsonPath('data.allowed_transitions', ['pagado', 'cancelado'])
            ->assertJsonPath('data.total', '27.75')
            ->assertJsonPath('data.shipping_address.city', 'Quito')
            ->assertJsonPath('data.status_history.0.to', 'pendiente');

        $this->assertSame(3, $a->fresh()->stock);
        $this->assertSame(0, $b->fresh()->stock);
        $order = Order::first();
        $this->assertSame($this->norte->id, $order->tenant_id);
        $this->assertSame(2, InventoryMovement::where('order_id', $order->id)->where('type', 'venta')->count());
        $this->assertSame(1, ActivityLog::where('subject_type', 'order')->where('subject_id', $order->id)->count());
    }

    public function test_precio_lo_decide_el_servidor(): void
    {
        $p = $this->product($this->norte, ['price' => '100.00', 'stock' => 5]);

        $this->actingAsApi($this->client($this->norte))
            ->crear([['product_id' => $p->id, 'quantity' => 1, 'price' => '0.01']])
            ->assertCreated()->assertJsonPath('data.total', '100.00');
    }

    public function test_stock_insuficiente_responde_409_y_no_cambia_nada(): void
    {
        $p = $this->product($this->norte, ['stock' => 1]);

        $this->actingAsApi($this->client($this->norte))->crear([['product_id' => $p->id, 'quantity' => 2]])
            ->assertStatus(409)
            ->assertJsonPath('shortages.0.available', 1);

        $this->assertSame(1, $p->fresh()->stock);
        $this->assertSame(0, Order::count());
    }

    public function test_validaciones(): void
    {
        $p = $this->product($this->norte);
        $this->actingAsApi($this->client($this->norte));

        $this->crear([])->assertUnprocessable()->assertJsonValidationErrors('items');
        $this->crear([['product_id' => $p->id, 'quantity' => 0]])->assertUnprocessable()->assertJsonValidationErrors('items.0.quantity');
        $this->crear([['product_id' => $p->id, 'quantity' => 1], ['product_id' => $p->id, 'quantity' => 1]])
            ->assertUnprocessable()->assertJsonValidationErrors('items.0.product_id');
        $inactive = $this->product($this->norte, ['active' => false]);
        $this->crear([['product_id' => $inactive->id, 'quantity' => 1]])->assertUnprocessable();
    }

    public function test_flujo_completo_pendiente_pagado_procesando_enviado(): void
    {
        Storage::fake('local');
        $p = $this->product($this->norte, ['stock' => 5, 'price' => '20.00']);
        $juan = $this->client($this->norte);
        $id = $this->actingAsApi($juan)->crear([['product_id' => $p->id, 'quantity' => 1]])->json('data.id');

        // El cliente paga: pendiente → pagado.
        $this->pagar($id)->assertOk()
            ->assertJsonPath('data.status', 'pagado')
            ->assertJsonPath('data.payments.0.status', 'aprobado')
            ->assertJsonPath('data.payments.0.card_last4', '1111');

        // El cliente no puede avanzar el flujo (alcance pedidos:gestionar).
        $this->estado($id, 'procesando')->assertForbidden();

        $admin = $this->admin($this->norte, ['name' => 'Admin Norte']);
        $this->actingAsApi($admin);
        $this->estado($id, 'enviado')->assertStatus(409)->assertJsonPath('allowed_transitions', ['procesando', 'cancelado']);
        $this->estado($id, 'procesando')->assertOk()->assertJsonPath('data.status', 'procesando');
        $this->estado($id, 'enviado', 'Entregado a Servientrega')->assertOk()
            ->assertJsonPath('data.status', 'enviado')
            ->assertJsonPath('data.allowed_transitions', [])
            ->assertJsonCount(4, 'data.status_history')
            ->assertJsonPath('data.status_history.3.by', 'Admin Norte')
            ->assertJsonPath('data.status_history.3.comment', 'Entregado a Servientrega');

        $this->estado($id, 'cancelado')->assertStatus(409); // enviado es estado final
    }

    public function test_pago_rechazado_queda_registrado_y_el_pedido_sigue_pendiente(): void
    {
        $p = $this->product($this->norte, ['stock' => 5]);
        $juan = $this->client($this->norte);
        $id = $this->actingAsApi($juan)->crear([['product_id' => $p->id, 'quantity' => 1]])->json('data.id');

        $this->pagar($id, self::TARJETA_RECHAZADA)->assertStatus(402)->assertJsonPath('message', 'Pago rechazado: Fondos insuficientes.');
        $this->pagar($id, '1234')->assertStatus(402)->assertJsonPath('message', 'Pago rechazado: Número de tarjeta inválido.');

        $this->assertSame('pendiente', Order::find($id)->status->value);
        $this->assertSame(2, Payment::where('order_id', $id)->where('status', 'rechazado')->count());

        $this->pagar($id)->assertOk();
        $this->pagar($id)->assertStatus(409); // no se cobra dos veces
        $this->assertSame(1, Payment::where('order_id', $id)->where('status', 'aprobado')->count());
    }

    public function test_cancelar_pedido_pagado_repone_stock_y_reembolsa_una_sola_vez(): void
    {
        $juan = $this->client($this->norte);
        $p = $this->product($this->norte, ['stock' => 5]);
        $id = $this->actingAsApi($juan)->crear([['product_id' => $p->id, 'quantity' => 2]])->json('data.id');
        $this->pagar($id)->assertOk();

        $this->estado($id, 'cancelado')->assertOk()->assertJsonPath('data.status', 'cancelado')
            ->assertJsonPath('data.payments.0.status', 'reembolsado');
        $this->estado($id, 'cancelado')->assertStatus(409);

        $this->assertSame(5, $p->fresh()->stock);
        $this->assertSame(1, InventoryMovement::where('order_id', $id)->where('type', 'reposicion')->count());
    }

    public function test_cliente_no_cancela_un_pedido_que_ya_se_esta_procesando(): void
    {
        $juan = $this->client($this->norte);
        $p = $this->product($this->norte, ['stock' => 5]);
        $id = $this->actingAsApi($juan)->crear([['product_id' => $p->id, 'quantity' => 1]])->json('data.id');
        $this->pagar($id)->assertOk();
        $this->actingAsApi($this->admin($this->norte))->estado($id, 'procesando')->assertOk();

        $this->actingAsApi($juan)->estado($id, 'cancelado')->assertForbidden()
            ->assertJson(['message' => 'El pedido ya se está procesando: solo la tienda puede cancelarlo.']);
        $this->actingAsApi($this->admin($this->norte))->estado($id, 'cancelado')->assertOk();
        $this->assertSame(5, $p->fresh()->stock);
    }

    public function test_cliente_no_ve_ni_cancela_pedidos_de_otro_cliente(): void
    {
        $p = $this->product($this->norte, ['stock' => 5]);
        $id = $this->actingAsApi($this->client($this->norte))->crear([['product_id' => $p->id, 'quantity' => 1]])->json('data.id');

        $otro = $this->client($this->norte);
        $this->actingAsApi($otro)->getJson("/api/tienda-norte/pedidos/{$id}")->assertForbidden();
        $this->actingAsApi($otro)->estado($id, 'cancelado')->assertForbidden();
        $this->actingAsApi($otro)->pagar($id)->assertForbidden();
        $this->actingAsApi($otro)->getJson('/api/tienda-norte/pedidos')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_el_pago_encola_la_factura_y_la_notificacion(): void
    {
        Queue::fake();
        Notification::fake();
        $juan = $this->client($this->norte);
        $p = $this->product($this->norte, ['stock' => 5]);
        $id = $this->actingAsApi($juan)->crear([['product_id' => $p->id, 'quantity' => 1]])->json('data.id');

        $this->pagar($id)->assertOk();

        Queue::assertPushed(GenerarFacturaPdf::class, fn ($job) => $job->orderId === $id && $job->tenantId === $this->norte->id);
        Notification::assertSentTo($juan, PedidoActualizado::class, fn ($n) => $n->to === 'pagado' && $n instanceof \Illuminate\Contracts\Queue\ShouldQueue);
        Notification::assertSentToTimes($juan, PedidoActualizado::class, 2); // creado + pagado
    }

    public function test_job_genera_la_factura_pdf_y_se_descarga(): void
    {
        Storage::fake('local');
        $juan = $this->client($this->norte);
        $p = $this->product($this->norte, ['stock' => 5]);
        $id = $this->actingAsApi($juan)->crear([['product_id' => $p->id, 'quantity' => 1]])->json('data.id');

        $this->getJson("/api/tienda-norte/pedidos/{$id}/factura")->assertNotFound();
        $this->pagar($id)->assertOk(); // la cola es "sync" en pruebas: el job corre al instante

        $path = "facturas/tienda-norte/factura-{$id}.pdf";
        Storage::disk('local')->assertExists($path);
        $this->assertStringStartsWith('%PDF', Storage::disk('local')->get($path));
        $this->assertSame($path, Order::find($id)->invoice_path);

        $this->get("/api/tienda-norte/pedidos/{$id}/factura")->assertOk()->assertDownload("factura-{$id}.pdf");
        $this->getJson('/api/tienda-norte/notificaciones')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.data.to', 'pagado');
    }

    public function test_para_pagar_se_usa_el_endpoint_de_pago(): void
    {
        $p = $this->product($this->norte, ['stock' => 5]);
        $id = $this->actingAsApi($this->client($this->norte))->crear([['product_id' => $p->id, 'quantity' => 1]])->json('data.id');
        $this->estado($id, 'pagado')->assertUnprocessable();
    }

    public function test_kardex_solo_admin(): void
    {
        $p = $this->product($this->norte, ['stock' => 5]);
        $this->actingAsApi($this->client($this->norte))->getJson("/api/tienda-norte/productos/{$p->id}/movimientos")->assertForbidden();
        $this->actingAsApi($this->admin($this->norte))->getJson("/api/tienda-norte/productos/{$p->id}/movimientos")->assertOk();
    }

    public function test_metricas_en_cabeceras(): void
    {
        $this->actingAsApi($this->client($this->norte))->getJson('/api/tienda-norte/productos')
            ->assertOk()->assertHeader('X-Response-Time-Ms')->assertHeader('X-Query-Count');
    }
}
