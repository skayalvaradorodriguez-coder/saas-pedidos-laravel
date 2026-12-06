<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Support\Tenancy\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

/** Tema 3: middlewares de autenticación, autorización y aislamiento de datos multitenant. */
class TenantIsolationTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenants();
    }

    public function test_tienda_inexistente_o_inactiva_responde_404(): void
    {
        $this->getJson('/api/tienda-fantasma')->assertNotFound()->assertJson(['message' => 'Tienda no encontrada.']);

        $this->sur->update(['active' => false]);
        $this->getJson('/api/tienda-sur')->assertNotFound();
        $this->get('/tienda-sur')->assertNotFound();
    }

    public function test_la_respuesta_indica_la_tienda_resuelta(): void
    {
        $this->getJson('/api/tienda-norte')->assertOk()
            ->assertHeader('X-Tenant', 'tienda-norte')
            ->assertJsonPath('data.name', 'Tienda Norte');
    }

    public function test_sin_token_responde_401(): void
    {
        $this->getJson('/api/tienda-norte/pedidos')->assertUnauthorized();
    }

    public function test_el_token_lleva_claims_de_tienda_rol_y_alcances(): void
    {
        $this->client($this->norte, ['email' => 'juan@demo.test']);

        $login = $this->postJson('/api/tienda-norte/login', ['email' => 'juan@demo.test', 'password' => 'password'])->assertOk();
        $login->assertJsonPath('user.role', 'cliente')->assertJsonPath('user.tenant', 'tienda-norte');

        $abilities = DB::table('personal_access_tokens')->value('abilities');
        $this->assertContains("tenant:{$this->norte->id}", json_decode($abilities, true));
        $this->assertContains('pedidos:crear', json_decode($abilities, true));
        $this->assertNotContains('pedidos:gestionar', json_decode($abilities, true));

        // Token real en el header Authorization: funciona en su tienda y es rechazado en la otra.
        $token = $login->json('token');
        $this->withToken($token)->getJson('/api/tienda-norte/me')->assertOk();
        $this->withToken($token)->getJson('/api/tienda-sur/productos')
            ->assertForbidden()->assertJson(['message' => 'Tu cuenta pertenece a otra tienda.']);
    }

    public function test_token_sin_el_alcance_requerido_responde_403(): void
    {
        $juan = $this->client($this->norte);

        // Token solo de lectura: puede listar, no puede crear pedidos.
        $this->actingAsApi($juan, ["tenant:{$this->norte->id}", 'pedidos:leer']);
        $this->getJson('/api/tienda-norte/pedidos')->assertOk();
        $this->postJson('/api/tienda-norte/pedidos', ['items' => []])->assertForbidden();
    }

    public function test_token_con_claim_de_otra_tienda_responde_403(): void
    {
        $juan = $this->client($this->norte);
        $this->actingAsApi($juan, ["tenant:{$this->sur->id}", 'pedidos:leer'])
            ->getJson('/api/tienda-norte/pedidos')
            ->assertForbidden()->assertJson(['message' => 'El token no fue emitido para esta tienda.']);
    }

    public function test_cada_tienda_solo_lista_sus_productos(): void
    {
        $this->product($this->norte, ['name' => 'Laptop Norte']);
        $this->product($this->sur, ['name' => 'Silla Sur']);

        $this->actingAsApi($this->client($this->norte))->getJson('/api/tienda-norte/productos')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Laptop Norte');

        $this->actingAsApi($this->client($this->sur))->getJson('/api/tienda-sur/productos')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Silla Sur');
    }

    public function test_id_de_otra_tienda_en_la_url_responde_404(): void
    {
        $productoSur = $this->product($this->sur);

        $this->actingAsApi($this->admin($this->norte))
            ->getJson("/api/tienda-norte/productos/{$productoSur->id}")
            ->assertNotFound()->assertJson(['message' => 'Recurso no encontrado.']);
    }

    public function test_admin_no_ve_ni_gestiona_pedidos_de_otra_tienda(): void
    {
        $maria = $this->client($this->sur);
        $p = $this->product($this->sur, ['stock' => 5]);
        $orderId = $this->actingAsApi($maria)->postJson('/api/tienda-sur/pedidos', ['items' => [['product_id' => $p->id, 'quantity' => 1]]])
            ->assertCreated()->json('data.id');

        $adminNorte = $this->admin($this->norte);
        $this->actingAsApi($adminNorte)->getJson("/api/tienda-norte/pedidos/{$orderId}")->assertNotFound();
        $this->actingAsApi($adminNorte)->putJson("/api/tienda-norte/pedidos/{$orderId}/estado", ['estado' => 'cancelado'])->assertNotFound();
        $this->actingAsApi($adminNorte)->getJson('/api/tienda-norte/pedidos')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAsApi($adminNorte)->getJson("/api/tienda-sur/pedidos/{$orderId}")->assertForbidden();

        $this->assertSame('pendiente', Order::find($orderId)->status->value);
    }

    public function test_no_se_puede_pedir_un_producto_de_otra_tienda(): void
    {
        $productoSur = $this->product($this->sur, ['stock' => 10]);

        $this->actingAsApi($this->client($this->norte))
            ->postJson('/api/tienda-norte/pedidos', ['items' => [['product_id' => $productoSur->id, 'quantity' => 1]]])
            ->assertUnprocessable()
            ->assertJsonPath('errors', ['items.0.product_id' => ["El producto {$productoSur->id} no existe."]]);

        $this->assertSame(10, $productoSur->fresh()->stock);
        $this->assertSame(0, Order::count());
    }

    public function test_mismo_email_en_dos_tiendas_y_login_aislado(): void
    {
        $this->client($this->norte, ['email' => 'compartido@demo.test', 'password' => 'clave-norte']);
        $this->client($this->sur, ['email' => 'compartido@demo.test', 'password' => 'clave-sur']);

        $this->postJson('/api/tienda-norte/login', ['email' => 'compartido@demo.test', 'password' => 'clave-norte'])
            ->assertOk()->assertJsonPath('user.tenant', 'tienda-norte');
        $this->postJson('/api/tienda-sur/login', ['email' => 'compartido@demo.test', 'password' => 'clave-norte'])
            ->assertUnprocessable();
    }

    public function test_registro_crea_el_cliente_en_la_tienda_de_la_url(): void
    {
        $this->postJson('/api/tienda-sur/register', ['name' => 'Nueva', 'email' => 'nueva@demo.test', 'password' => 'password123'])
            ->assertCreated()->assertJsonPath('user.role', 'cliente')->assertJsonPath('user.tenant', 'tienda-sur');

        $this->assertDatabaseHas('users', ['email' => 'nueva@demo.test', 'tenant_id' => $this->sur->id]);
        // No se puede escalar a admin ni elegir otra tienda por asignación masiva.
        $this->postJson('/api/tienda-sur/register', ['name' => 'X', 'email' => 'x@demo.test', 'password' => 'password123', 'role' => 'admin', 'tenant_id' => $this->norte->id])
            ->assertCreated()->assertJsonPath('user.role', 'cliente')->assertJsonPath('user.tenant', 'tienda-sur');
    }

    public function test_capa_1_global_scope_y_tenant_id_automatico(): void
    {
        $this->product($this->norte);
        $this->product($this->norte);
        $this->product($this->sur);
        $tenants = app(TenantManager::class);

        $this->assertSame(3, Product::count()); // sin tienda activa (consola/seeder) no filtra
        $this->assertSame(2, $tenants->runFor($this->norte, fn () => Product::count()));
        $this->assertSame(1, $tenants->runFor($this->sur, fn () => Product::count()));

        $nuevo = $tenants->runFor($this->sur, fn () => Product::create(['sku' => 'AUTO-1', 'name' => 'Auto', 'price' => 1, 'stock' => 1]));
        $this->assertSame($this->sur->id, $nuevo->tenant_id);
    }

    public function test_capa_2_row_level_security_de_postgresql(): void
    {
        $this->product($this->norte);
        $this->product($this->norte);
        $productoSur = $this->product($this->sur);
        $tenants = app(TenantManager::class);

        // Consultas SQL "crudas" (sin Eloquent ni global scope): las filtra PostgreSQL.
        $this->assertSame(3, DB::table('products')->count());
        $this->assertSame(2, $tenants->runFor($this->norte, fn () => DB::table('products')->count()));
        $this->assertSame(0, $tenants->runFor($this->norte, fn () => DB::table('products')->where('id', $productoSur->id)->update(['stock' => 0])));

        // Insertar una fila de otra tienda viola la política WITH CHECK.
        $this->expectException(\Illuminate\Database\QueryException::class);
        $tenants->runFor($this->norte, fn () => DB::table('products')->insert([
            'tenant_id' => $this->sur->id, 'sku' => 'RLS-1', 'name' => 'Intruso', 'price' => 1, 'stock' => 1, 'active' => true,
        ]));
    }

    public function test_no_se_puede_guardar_un_registro_de_otra_tienda(): void
    {
        $productoNorte = $this->product($this->norte);

        $this->expectException(\LogicException::class);
        app(TenantManager::class)->runFor($this->sur, function () use ($productoNorte) {
            $productoNorte->name = 'Hackeado';
            $productoNorte->save();
        });
    }

    public function test_rbac_cliente_no_accede_a_rutas_de_admin(): void
    {
        $this->actingAsApi($this->client($this->norte))->getJson('/api/tienda-norte/admin/dashboard')
            ->assertForbidden();
        $this->actingAsApi($this->admin($this->norte))->getJson('/api/tienda-norte/admin/dashboard')->assertOk();
    }
}
