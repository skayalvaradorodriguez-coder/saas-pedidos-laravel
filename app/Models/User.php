<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\NewAccessToken;

/**
 * Usuario de UNA tienda. El email es único dentro de la tienda (tenant_id, email),
 * así que la misma persona puede tener cuenta en dos tiendas distintas.
 * Sus permisos vienen de los roles (tabla puente role_user).
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /** tenant_id NO es asignable masivamente. */
    protected $fillable = ['name', 'email', 'password'];

    protected $hidden = ['password', 'remember_token'];

    /** Los roles se cargan siempre con el usuario (los usan middleware, políticas y vistas). */
    protected $with = ['roles'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** belongsToMany: usuarios ↔ roles (tabla puente role_user). */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class)->withPivot('created_at');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function hasRole(string ...$slugs): bool
    {
        return $this->roles->whereIn('slug', $slugs)->isNotEmpty();
    }

    public function isAdmin(): bool
    {
        return $this->hasRole(Role::ADMIN);
    }

    public function roleName(): string
    {
        return $this->isAdmin() ? Role::ADMIN : Role::CLIENTE;
    }

    /** @return list<string> alcances sumados de todos sus roles */
    public function abilities(): array
    {
        return $this->roles->pluck('abilities')->flatten()->unique()->values()->all();
    }

    public function assignRole(string $slug): static
    {
        $this->roles()->syncWithoutDetaching([Role::idFor($slug) => ['created_at' => now()]]);
        $this->unsetRelation('roles');
        $this->load('roles');

        return $this;
    }

    /**
     * Token de Sanctum con "claims" de tienda y rol, más los alcances del rol:
     *   ["tenant:3", "role:cliente", "pedidos:leer", "pedidos:crear", ...]
     * El middleware EnsureTenantMember extrae tenant:<id> del token.
     */
    public function issueTenantToken(string $name = 'api'): NewAccessToken
    {
        return $this->createToken($name, array_merge(
            ["tenant:{$this->tenant_id}", 'role:'.$this->roleName()],
            $this->abilities(),
        ));
    }
}
