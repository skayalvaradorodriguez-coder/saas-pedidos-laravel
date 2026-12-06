<?php

namespace Database\Factories;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Tenant> */
class TenantFactory extends Factory
{
    public function definition(): array
    {
        $name = 'Tienda '.fake()->unique()->lexify('?????');

        return [
            'slug' => str($name)->slug()->toString(),
            'name' => $name,
            'plan' => Tenant::PLAN_BASICO,
            'primary_color' => '#2563eb',
            'active' => true,
        ];
    }
}
