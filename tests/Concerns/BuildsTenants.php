<?php

namespace Tests\Concerns;

use App\Models\Category;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

/** Ayudantes para crear dos tiendas con datos propios en las pruebas. */
trait BuildsTenants
{
    protected Tenant $norte;
    protected Tenant $sur;

    protected function setUpTenants(): void
    {
        $this->norte = Tenant::factory()->create(['slug' => 'tienda-norte', 'name' => 'Tienda Norte', 'plan' => 'pro']);
        $this->sur = Tenant::factory()->create(['slug' => 'tienda-sur', 'name' => 'Tienda Sur', 'primary_color' => '#059669']);
    }

    protected function product(Tenant $tenant, array $attributes = []): Product
    {
        return Product::factory()->create(['tenant_id' => $tenant->id] + $attributes);
    }

    protected function category(Tenant $tenant, string $name): Category
    {
        return Category::factory()->create(['tenant_id' => $tenant->id, 'name' => $name, 'slug' => str($name)->slug()->toString()]);
    }

    protected function client(Tenant $tenant, array $attributes = []): User
    {
        return User::factory()->forTenant($tenant)->create($attributes);
    }

    protected function admin(Tenant $tenant, array $attributes = []): User
    {
        return User::factory()->forTenant($tenant)->admin()->create($attributes);
    }

    /** Autentica como lo haría un token real: claims de tienda/rol + alcances del rol. */
    protected function actingAsApi(User $user, ?array $abilities = null): static
    {
        Sanctum::actingAs($user, $abilities ?? array_merge(
            ["tenant:{$user->tenant_id}", 'role:'.$user->roleName()],
            $user->abilities(),
        ));

        return $this;
    }

    protected function api(Tenant $tenant, string $path = ''): string
    {
        return '/api/'.$tenant->slug.$path;
    }
}
