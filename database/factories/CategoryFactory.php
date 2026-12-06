<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Tenant;
use App\Support\Tenancy\TenantManager;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Category> */
class CategoryFactory extends Factory
{
    public function definition(): array
    {
        $name = ucfirst(fake()->unique()->word()).' '.fake()->numberBetween(1, 9999);

        return ['tenant_id' => fn () => app(TenantManager::class)->id() ?? Tenant::factory(), 'name' => $name, 'slug' => str($name)->slug()->toString()];
    }
}
