<?php

namespace App\Support\Tenancy;

use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Contexto de la tienda (tenant) de la solicitud actual.
 *
 * Lo establece el middleware IdentifyTenant y lo usan:
 *   - el global scope TenantScope (capa 1: Eloquent añade WHERE tenant_id = ?);
 *   - PostgreSQL Row Level Security (capa 2: la variable de sesión app.tenant_id).
 */
class TenantManager
{
    private ?Tenant $current = null;

    public function set(Tenant $tenant): void
    {
        $this->current = $tenant;
        $this->syncDatabase((string) $tenant->id);
    }

    public function forget(): void
    {
        $this->current = null;
        $this->syncDatabase('');
    }

    public function check(): bool
    {
        return $this->current !== null;
    }

    public function get(): ?Tenant
    {
        return $this->current;
    }

    public function id(): ?int
    {
        return $this->current?->id;
    }

    public function getOrFail(): Tenant
    {
        return $this->current ?? throw new RuntimeException('No hay una tienda (tenant) activa en esta solicitud.');
    }

    /** Ejecuta $callback con $tenant activo y restaura el anterior (seeders, jobs, comandos, pruebas). */
    public function runFor(Tenant $tenant, callable $callback): mixed
    {
        $previous = $this->current;
        $this->set($tenant);

        try {
            return $callback($tenant);
        } finally {
            $previous ? $this->set($previous) : $this->forget();
        }
    }

    /** "Inyecta el contexto a la BD": PostgreSQL filtra las filas con esta variable (RLS). */
    private function syncDatabase(string $tenantId): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::select("select set_config('app.tenant_id', ?, false)", [$tenantId]);
        }
    }
}
