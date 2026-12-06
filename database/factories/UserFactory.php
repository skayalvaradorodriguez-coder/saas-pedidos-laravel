<?php

namespace Database\Factories;

use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantManager;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Las factories crean modelos sin protección de asignación masiva, así que aquí
 * sí se puede fijar tenant_id.
 *
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            // La tienda activa o, si no hay, una tienda nueva.
            'tenant_id' => fn () => app(TenantManager::class)->id() ?? Tenant::factory(),
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /** Por defecto el usuario es cliente (rol en la tabla puente). */
    public function configure(): static
    {
        return $this->afterCreating(function (User $user) {
            if (! $user->roles()->exists()) {
                $user->assignRole(Role::CLIENTE);
            }
        });
    }

    public function forTenant(Tenant $tenant): static
    {
        return $this->state(fn () => ['tenant_id' => $tenant->id]);
    }

    public function admin(): static
    {
        return $this->afterCreating(function (User $user) {
            $user->roles()->sync([Role::idFor(Role::ADMIN) => ['created_at' => now()]]);
            $user->unsetRelation('roles');
            $user->load('roles');
        });
    }

    public function unverified(): static
    {
        return $this->state(fn () => ['email_verified_at' => null]);
    }
}
