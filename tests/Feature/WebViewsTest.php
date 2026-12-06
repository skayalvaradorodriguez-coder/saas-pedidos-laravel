<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

/** Tema 1 (MVC): las vistas Blade de cliente y administrador, siempre dentro de una tienda. */
class WebViewsTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        \Illuminate\Support\Facades\Storage::fake('local');
        $this->setUpTenants();
    }

    public function test_portada_lista_las_tiendas(): void
    {
        $this->get('/')->assertOk()->assertSee('Tienda Norte')->assertSee('Tienda Sur');
    }

    public function test_catalogo_muestra_solo_productos_de_la_tienda_y_filtra_por_categoria(): void
    {
        $audio = $this->category($this->norte, 'Audio');
        $parlante = $this->product($this->norte, ['name' => 'Parlante Norte']);
        $parlante->categories()->attach($audio);
        $this->product($this->norte, ['name' => 'Mouse Norte']);
        $this->product($this->sur, ['name' => 'Silla Sur']);

        $this->get('/tienda-norte')->assertOk()
            ->assertSee('Parlante Norte')->assertSee('Mouse Norte')->assertDontSee('Silla Sur')
            ->assertSee('#2563eb', false);

        $this->get('/tienda-norte?categoria=audio')->assertOk()
            ->assertSee('Parlante Norte')->assertDontSee('Mouse Norte');

        $this->get('/tienda-sur')->assertOk()->assertSee('Silla Sur')->assertDontSee('Parlante Norte')
            ->assertSee('#059669', false);
    }

    public function test_detalle_de_producto_de_otra_tienda_da_404(): void
    {
        $silla = $this->product($this->sur);
        $this->get("/tienda-norte/productos/{$silla->id}")->assertNotFound();
        $this->get("/tienda-sur/productos/{$silla->id}")->assertOk();
    }

    public function test_login_web_por_tienda(): void
    {
        $this->client($this->norte, ['email' => 'juan@demo.test']);

        $this->post('/tienda-sur/login', ['email' => 'juan@demo.test', 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/tienda-norte/login', ['email' => 'juan@demo.test', 'password' => 'password'])->assertRedirect('/tienda-norte');
        $this->assertAuthenticated();
    }

    public function test_invitado_es_enviado_al_login_de_su_tienda(): void
    {
        $this->get('/tienda-sur/mis-pedidos')->assertRedirect('/tienda-sur/login');
        $this->get('/tienda-sur/admin')->assertRedirect('/tienda-sur/login');
    }

    public function test_sesion_de_otra_tienda_recibe_403(): void
    {
        $juan = $this->client($this->norte);
        $this->actingAs($juan)->get('/tienda-sur')->assertForbidden()->assertSee('Tu cuenta pertenece a otra tienda.');
        $this->actingAs($juan)->get('/tienda-sur/mis-pedidos')->assertForbidden();
    }

    public function test_carrito_y_checkout_crean_el_pedido_con_direccion(): void
    {
        $juan = $this->client($this->norte, ['name' => 'Juan Pérez']);
        $p = $this->product($this->norte, ['name' => 'Teclado', 'price' => '20.00', 'stock' => 5]);

        $this->actingAs($juan)->post('/tienda-norte/carrito', ['product_id' => $p->id, 'quantity' => 2])->assertRedirect();
        $this->get('/tienda-norte/carrito')->assertOk()->assertSee('Teclado')->assertSee('40.00');
        $this->get('/tienda-norte/checkout')->assertOk()->assertSee('Juan Pérez');

        $response = $this->post('/tienda-norte/checkout', ['recipient' => 'Juan Pérez', 'address' => 'Av. Amazonas 123', 'city' => 'Quito', 'phone' => '0991234567']);

        $order = Order::with('shippingAddress')->firstOrFail();
        $response->assertRedirect("/tienda-norte/mis-pedidos/{$order->id}");
        $this->assertSame('Quito', $order->shippingAddress->city);
        $this->assertSame(3, $p->fresh()->stock);

        $this->get("/tienda-norte/mis-pedidos/{$order->id}")->assertOk()->assertSee('Av. Amazonas 123')->assertSee('Pendiente');
        $this->get('/tienda-norte/mis-pedidos')->assertOk()->assertSee('40.00');
        $this->get('/tienda-norte/carrito')->assertSee('Tu carrito está vacío');
    }

    public function test_checkout_web_con_stock_insuficiente_vuelve_con_mensaje(): void
    {
        $juan = $this->client($this->norte);
        $p = $this->product($this->norte, ['name' => 'Cable', 'stock' => 1]);

        $this->actingAs($juan)->post('/tienda-norte/carrito', ['product_id' => $p->id, 'quantity' => 3]);
        $this->from('/tienda-norte/checkout')
            ->post('/tienda-norte/checkout', ['recipient' => 'J', 'address' => 'A', 'city' => 'C', 'phone' => '1'])
            ->assertRedirect('/tienda-norte/checkout')
            ->assertSessionHas('error');
        $this->assertSame(0, Order::count());
    }

    public function test_no_se_agrega_al_carrito_un_producto_de_otra_tienda(): void
    {
        $silla = $this->product($this->sur);
        $this->post('/tienda-norte/carrito', ['product_id' => $silla->id])->assertNotFound();
    }

    public function test_carrito_separado_por_tienda(): void
    {
        $pn = $this->product($this->norte, ['name' => 'Producto Norte']);
        $this->post('/tienda-norte/carrito', ['product_id' => $pn->id]);

        $this->get('/tienda-norte/carrito')->assertSee('Producto Norte');
        $this->get('/tienda-sur/carrito')->assertDontSee('Producto Norte')->assertSee('Tu carrito está vacío');
    }

    public function test_cliente_cancela_su_pedido_desde_la_vista(): void
    {
        $juan = $this->client($this->norte);
        $p = $this->product($this->norte, ['stock' => 5]);
        $this->actingAs($juan)->post('/tienda-norte/carrito', ['product_id' => $p->id, 'quantity' => 2]);
        $this->post('/tienda-norte/checkout', ['recipient' => 'J', 'address' => 'A', 'city' => 'C', 'phone' => '1']);
        $order = Order::firstOrFail();

        $this->post("/tienda-norte/mis-pedidos/{$order->id}/cancelar")->assertRedirect();
        $this->assertSame('cancelado', $order->fresh()->status->value);
        $this->assertSame(5, $p->fresh()->stock);
    }

    public function test_panel_admin_solo_para_administradores(): void
    {
        $this->actingAs($this->client($this->norte))->get('/tienda-norte/admin')->assertForbidden();

        $this->actingAs($this->admin($this->norte))->get('/tienda-norte/admin')->assertOk()
            ->assertSee('Panel de Tienda Norte')->assertSee('Pedidos por estado');
    }

    public function test_admin_gestiona_pedidos_desde_la_vista(): void
    {
        $juan = $this->client($this->norte, ['name' => 'Juan Pérez']);
        $p = $this->product($this->norte, ['stock' => 5]);
        $this->actingAs($juan)->post('/tienda-norte/carrito', ['product_id' => $p->id]);
        $this->post('/tienda-norte/checkout', ['recipient' => 'J', 'address' => 'A', 'city' => 'C', 'phone' => '1']);
        $order = Order::firstOrFail();
        $this->post("/tienda-norte/mis-pedidos/{$order->id}/pagar", ['metodo' => 'transferencia'])->assertSessionHas('success');

        $admin = $this->admin($this->norte);
        $this->actingAs($admin)->get('/tienda-norte/admin/pedidos?estado=pagado')->assertOk()->assertSee('Juan Pérez')->assertSee('Procesar');
        $this->post("/tienda-norte/admin/pedidos/{$order->id}/estado", ['status' => 'procesando', 'comment' => 'Armando la caja'])->assertRedirect();
        $this->get("/tienda-norte/admin/pedidos/{$order->id}")->assertOk()->assertSee('Armando la caja')->assertSee('Procesando')->assertSee('transferencia');

        // Transición inválida: vuelve con mensaje de error, sin cambiar el estado.
        $this->from("/tienda-norte/admin/pedidos/{$order->id}")
            ->post("/tienda-norte/admin/pedidos/{$order->id}/estado", ['status' => 'pagado'])
            ->assertSessionHas('error');
        $this->assertSame('procesando', $order->fresh()->status->value);
    }

    public function test_pago_con_tarjeta_desde_la_vista_factura_y_notificaciones(): void
    {
        $juan = $this->client($this->norte);
        $p = $this->product($this->norte, ['stock' => 5, 'price' => '15.00']);
        $this->actingAs($juan)->post('/tienda-norte/carrito', ['product_id' => $p->id]);
        $this->post('/tienda-norte/checkout', ['recipient' => 'J', 'address' => 'A', 'city' => 'C', 'phone' => '1']);
        $order = Order::firstOrFail();

        $this->get("/tienda-norte/mis-pedidos/{$order->id}")->assertOk()->assertSee('Pagar $15.00', false);

        $this->from("/tienda-norte/mis-pedidos/{$order->id}")
            ->post("/tienda-norte/mis-pedidos/{$order->id}/pagar", ['metodo' => 'tarjeta', 'numero_tarjeta' => '4000 0000 0000 0002'])
            ->assertSessionHas('error', 'Pago rechazado: Fondos insuficientes.');

        $this->post("/tienda-norte/mis-pedidos/{$order->id}/pagar", ['metodo' => 'tarjeta', 'numero_tarjeta' => '4111 1111 1111 1111'])
            ->assertSessionHas('success');

        $this->get("/tienda-norte/mis-pedidos/{$order->id}")->assertOk()
            ->assertSee('Pagado')->assertSee('**** 1111')->assertSee('Descargar factura PDF');
        $this->get("/tienda-norte/mis-pedidos/{$order->id}/factura")->assertOk()->assertDownload("factura-{$order->id}.pdf");
        $this->get('/tienda-norte/notificaciones')->assertOk()->assertSee('Transacción financiera validada');
    }

    public function test_admin_crea_producto_con_categorias_y_sku_unico_por_tienda(): void
    {
        $admin = $this->admin($this->norte);
        $audio = $this->category($this->norte, 'Audio');
        $categoriaSur = $this->category($this->sur, 'Hogar');
        $this->product($this->sur, ['sku' => 'NUEVO-1']); // mismo SKU en otra tienda: permitido

        $this->actingAs($admin)->post('/tienda-norte/admin/productos', [
            'sku' => 'NUEVO-1', 'name' => 'Parlante', 'price' => '30', 'stock' => 7, 'active' => '1', 'categories' => [$audio->id],
        ])->assertRedirect('/tienda-norte/admin/productos');

        $p = Product::where('tenant_id', $this->norte->id)->where('sku', 'NUEVO-1')->firstOrFail();
        $this->assertSame([$audio->id], $p->categories()->pluck('categories.id')->all());
        $this->assertDatabaseHas('inventory_movements', ['product_id' => $p->id, 'type' => 'ajuste', 'quantity' => 7]);

        // SKU repetido en la misma tienda y categoría de otra tienda: rechazados.
        $this->post('/tienda-norte/admin/productos', ['sku' => 'NUEVO-1', 'name' => 'X', 'price' => 1, 'stock' => 1])->assertSessionHasErrors('sku');
        $this->post('/tienda-norte/admin/productos', ['sku' => 'OTRO-1', 'name' => 'X', 'price' => 1, 'stock' => 1, 'categories' => [$categoriaSur->id]])
            ->assertSessionHasErrors('categories.0');

        $this->get('/tienda-norte/admin/productos')->assertOk()->assertSee('Parlante')->assertSee('Audio');
        $this->get("/tienda-norte/admin/productos/{$p->id}/kardex")->assertOk()->assertSee('ajuste');
    }

    public function test_admin_ajusta_stock_y_queda_en_el_kardex(): void
    {
        $admin = $this->admin($this->norte);
        $p = $this->product($this->norte, ['sku' => 'AJU-1', 'name' => 'Ajustable', 'price' => '5.00', 'stock' => 2]);

        $this->actingAs($admin)->get("/tienda-norte/admin/productos/{$p->id}/editar")->assertOk()->assertSee('AJU-1');
        $this->put("/tienda-norte/admin/productos/{$p->id}", ['sku' => 'AJU-1', 'name' => 'Ajustable', 'price' => '5.00', 'stock' => 12, 'active' => '1'])
            ->assertRedirect();

        $this->assertSame(12, $p->fresh()->stock);
        $this->assertDatabaseHas('inventory_movements', ['product_id' => $p->id, 'type' => 'ajuste', 'quantity' => 10, 'stock_before' => 2, 'stock_after' => 12]);
        $this->assertDatabaseHas('activity_logs', ['subject_type' => 'product', 'subject_id' => $p->id, 'action' => 'producto.actualizado']);
    }

    public function test_registro_web_crea_cliente_en_la_tienda(): void
    {
        $this->post('/tienda-sur/registro', ['name' => 'Nuevo', 'email' => 'nuevo@demo.test', 'password' => 'password123', 'password_confirmation' => 'password123'])
            ->assertRedirect('/tienda-sur');

        $this->assertSame($this->sur->id, User::where('email', 'nuevo@demo.test')->value('tenant_id'));
    }
}
