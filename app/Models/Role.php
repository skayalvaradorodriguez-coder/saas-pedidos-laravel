<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Rol de usuario (RBAC). Sus "abilities" funcionan como los scopes de OAuth2:
 * se copian al token de Sanctum y las rutas exigen el alcance que necesitan.
 */
class Role extends Model
{
    public const ADMIN = 'admin';
    public const CLIENTE = 'cliente';

    /** Alcances por rol (matriz de permisos: leer / escribir / gestionar). */
    public const ABILITIES = [
        self::CLIENTE => ['productos:leer', 'pedidos:leer', 'pedidos:crear', 'pedidos:pagar', 'pedidos:cancelar'],
        self::ADMIN => [
            'productos:leer', 'productos:gestionar',
            'pedidos:leer', 'pedidos:crear', 'pedidos:pagar', 'pedidos:cancelar', 'pedidos:gestionar',
            'reportes:leer',
        ],
    ];

    protected $fillable = ['slug', 'name', 'abilities'];

    protected function casts(): array
    {
        return ['abilities' => 'array'];
    }

    /** Tabla puente role_user. */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('created_at');
    }

    /** Crea (o actualiza) los roles del sistema. Idempotente. */
    public static function syncDefaults(): void
    {
        foreach ([self::ADMIN => 'Administrador de la tienda', self::CLIENTE => 'Cliente'] as $slug => $name) {
            static::query()->updateOrCreate(['slug' => $slug], ['name' => $name, 'abilities' => self::ABILITIES[$slug]]);
        }
    }

    /** Id del rol; si los roles aún no existen, los crea. */
    public static function idFor(string $slug): int
    {
        $id = static::query()->where('slug', $slug)->value('id');
        if ($id === null) {
            static::syncDefaults();
            $id = static::query()->where('slug', $slug)->value('id');
        }

        return (int) $id;
    }
}
