<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Segunda capa de aislamiento multitenant: Row Level Security (RLS) de PostgreSQL.
 *
 * El middleware IdentifyTenant (vía TenantManager) ejecuta en cada solicitud:
 *     SELECT set_config('app.tenant_id', '<id>', false)
 * y PostgreSQL solo deja ver / insertar / modificar filas con ese tenant_id,
 * aunque una consulta olvide el filtro (por ejemplo, DB::table('products')->get()).
 *
 * Sin tienda activa (migraciones, seeders, comandos de consola, la portada "/")
 * la variable está vacía y la política no restringe.
 * La tabla users queda fuera: la autenticación debe encontrar al usuario para que
 * EnsureTenantMember pueda responder 403 "Tu cuenta pertenece a otra tienda".
 * FORCE hace que la política se aplique también al dueño de las tablas (el usuario de Laravel).
 */
return new class extends Migration
{
    private const TABLES = ['categories', 'products', 'orders', 'payments', 'inventory_movements', 'activity_logs'];

    public function up(): void
    {
        $condition = "CASE WHEN coalesce(current_setting('app.tenant_id', true), '') = '' THEN true "
            ."ELSE tenant_id = current_setting('app.tenant_id', true)::bigint END";

        foreach (self::TABLES as $table) {
            DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
            DB::statement("CREATE POLICY tenant_isolation ON {$table} USING ({$condition}) WITH CHECK ({$condition})");
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            DB::statement("DROP POLICY IF EXISTS tenant_isolation ON {$table}");
            DB::statement("ALTER TABLE {$table} NO FORCE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} DISABLE ROW LEVEL SECURITY");
        }
    }
};
