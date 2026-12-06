<?php

namespace App\Models\Concerns;

use App\Models\Tenant;
use App\Support\Tenancy\TenantManager;
use App\Support\Tenancy\TenantScope;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Modelo que pertenece a una tienda:
 *  - aplica TenantScope a todas sus consultas;
 *  - al crearse, completa tenant_id con la tienda activa;
 *  - impide guardar un registro de otra tienda.
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope());

        // "saving" se dispara ANTES que "creating", así que aquí se completa y se valida a la vez.
        static::saving(function ($model) {
            $tenantId = app(TenantManager::class)->id();
            if ($tenantId === null) {
                return; // consola / seeder sin tienda activa: se respeta el tenant_id explícito
            }

            if ($model->tenant_id === null) {
                $model->tenant_id = $tenantId;
            } elseif ((int) $model->tenant_id !== (int) $tenantId) {
                throw new \LogicException('Intento de guardar un registro de otra tienda.');
            }
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
