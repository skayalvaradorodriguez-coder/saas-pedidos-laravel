<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Order;
use App\Models\Product;
use App\Services\OrderService;
use App\Services\TenantDashboard;
use App\Support\Tenancy\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

/** Tema 2: relaciones Eloquent sobre la estructura relacional. */
class OrmRelationsTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    private Order $order;
    private Product $a;
    private Product $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenants();

        $this->a = $this->product($this->norte, ['sku' => 'A-1', 'price' => '10.00', 'stock' => 50]);
        $this->b = $this->product($this->norte, ['sku' => 'B-1', 'price' => '4.00', 'stock' => 50]);
        $juan = $this->client($this->norte, ['name' => 'Juan Pérez']);

        $this->order = app(TenantManager::class)->runFor($this->norte, fn () => app(OrderService::class)->create(
            $juan,
            [['product_id' => $this->a->id, 'quantity' => 2], ['product_id' => $this->b->id, 'quantity' => 1]],
            ['recipient' => 'Juan', 'address' => 'Av. 1', 'city' => 'Quito', 'phone' => '099'],
        ));
    }

    public function test_belongs_to_many_producto_categoria_con_pivote(): void
    {
        $audio = $this->category($this->norte, 'Audio');
        $redes = $this->category($this->norte, 'Redes');

        $this->a->categories()->sync([$audio->id, $redes->id]);
        $this->b->categories()->attach($audio);

        $this->assertEqualsCanonicalizing(['Audio', 'Redes'], $this->a->categories()->pluck('name')->all());
        $this->assertSame(2, $audio->products()->count());
        $this->assertSame(2, $audio->loadCount('products')->products_count);
    }

    public function test_belongs_to_many_pedido_producto_con_columnas_extra(): void
    {
        $products = $this->order->products()->orderBy('sku')->get();

        $this->assertSame(['A-1', 'B-1'], $products->pluck('sku')->all());
        $this->assertSame(2, $products[0]->pivot->quantity);
        $this->assertSame('20.00', $products[0]->pivot->subtotal);
        $this->assertSame(1, $this->a->orders()->count());
    }

    public function test_has_one_direccion_y_belongs_to(): void
    {
        $order = Order::with(['shippingAddress', 'user'])->find($this->order->id);

        $this->assertSame('Quito', $order->shippingAddress->city);
        $this->assertSame('Juan Pérez', $order->user->name);
        $this->assertSame($this->norte->id, $order->tenant_id);
    }

    public function test_has_many_through_tienda_lineas_de_pedido(): void
    {
        $this->assertSame(2, $this->norte->orderItems()->count());
        $this->assertSame(3, (int) $this->norte->orderItems()->sum('order_items.quantity'));
        $this->assertSame(0, $this->sur->orderItems()->count());
    }

    public function test_morph_many_y_morph_to_bitacora(): void
    {
        $log = ActivityLog::with('subject')->where('action', 'pedido.creado')->firstOrFail();

        $this->assertSame('order', $log->subject_type);
        $this->assertInstanceOf(Order::class, $log->subject);
        $this->assertSame($this->order->id, $log->subject->id);
        $this->assertSame(1, $this->order->activities()->count());
    }

    public function test_historial_de_estados(): void
    {
        $history = $this->order->statusHistory()->with('changedBy')->get();

        $this->assertCount(1, $history);
        $this->assertNull($history[0]->from_status);
        $this->assertSame('pendiente', $history[0]->to_status->value);
        $this->assertSame('Juan Pérez', $history[0]->changedBy->name);
    }

    public function test_belongs_to_many_usuarios_roles_tabla_puente(): void
    {
        $admin = $this->admin($this->norte);
        $juan = \App\Models\User::where('name', 'Juan Pérez')->first();

        $this->assertTrue($admin->isAdmin());
        $this->assertFalse($juan->isAdmin());
        $this->assertContains('pedidos:gestionar', $admin->abilities());
        $this->assertNotContains('pedidos:gestionar', $juan->abilities());
        $this->assertSame(1, \App\Models\Role::where('slug', 'admin')->firstOrFail()->users()->count());
        $this->assertDatabaseHas('role_user', ['user_id' => $juan->id]);
    }

    public function test_has_many_pagos_y_has_one_pago_exitoso(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $juan = \App\Models\User::where('name', 'Juan Pérez')->first();
        $tenants = app(TenantManager::class);

        $tenants->runFor($this->norte, function () use ($juan) {
            try {
                app(OrderService::class)->pay($this->order, $juan, 'tarjeta', '4000000000000002');
            } catch (\App\Exceptions\PaymentRejectedException) {
            }
            app(OrderService::class)->pay($this->order, $juan, 'tarjeta', '4111111111111111');
        });

        $order = Order::with(['payments', 'successfulPayment'])->find($this->order->id);
        $this->assertSame(['rechazado', 'aprobado'], $order->payments->pluck('status')->all());
        $this->assertSame('aprobado', $order->successfulPayment->status);
        $this->assertSame('1111', $order->successfulPayment->card_last4);
    }

    public function test_dashboard_agrega_con_with_sum_y_with_count(): void
    {
        $data = app(TenantManager::class)->runFor($this->norte, fn () => app(TenantDashboard::class)->build());

        $this->assertSame(1, $data['totals']['orders']);
        $this->assertSame(3, $data['totals']['units_sold']);
        $this->assertSame('24.00', number_format((float) $data['totals']['revenue'], 2, '.', ''));
        $this->assertSame('A-1', $data['topProducts']->first()->sku);
        $this->assertSame(2, (int) $data['topProducts']->first()->units_sold);
        $this->assertSame('Juan Pérez', $data['topCustomers']->first()->name);
        $this->assertSame(1, $data['byStatus']['pendiente']);
        $this->assertCount(1, $data['activity']);

        $sur = app(TenantManager::class)->runFor($this->sur, fn () => app(TenantDashboard::class)->build());
        $this->assertSame(0, $sur['totals']['orders']);
    }

    public function test_las_consultas_del_listado_no_crecen_con_los_pedidos(): void
    {
        $juan = \App\Models\User::where('name', 'Juan Pérez')->first();
        $count = function () use ($juan) {
            \Illuminate\Support\Facades\DB::flushQueryLog();
            \Illuminate\Support\Facades\DB::enableQueryLog();
            $this->actingAsApi($juan)->getJson('/api/tienda-norte/pedidos')->assertOk();

            return count(\Illuminate\Support\Facades\DB::getQueryLog());
        };

        $before = $count();
        app(TenantManager::class)->runFor($this->norte, function () use ($juan) {
            foreach (range(1, 5) as $i) {
                app(OrderService::class)->create($juan, [['product_id' => $this->a->id, 'quantity' => 1]]);
            }
        });
        $after = $count();

        $this->assertSame($before, $after, 'El listado de pedidos tiene consultas N+1.');
    }
}
