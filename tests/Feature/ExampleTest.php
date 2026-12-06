<?php

namespace Tests\Feature;

use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Prueba de humo: la portada del SaaS responde y lista las tiendas activas. */
class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_application_returns_a_successful_response(): void
    {
        Tenant::factory()->create(['name' => 'Tienda Demo']);

        $this->get('/')->assertOk()->assertSee('Tienda Demo');
    }
}
