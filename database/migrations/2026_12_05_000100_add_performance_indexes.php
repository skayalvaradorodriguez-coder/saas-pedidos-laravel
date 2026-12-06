<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Índices para las consultas reales del sistema; todos empiezan por tenant_id
 * porque cada consulta va filtrada por la tienda (global scope).
 * Migración separada y última para medir antes/después:
 *   php artisan migrate:rollback --step=1   /   php artisan migrate
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', fn (Blueprint $t) => $t->index(['tenant_id', 'active', 'name', 'id'], 'products_tenant_active_name_index'));
        Schema::table('orders', function (Blueprint $t) {
            $t->index(['tenant_id', 'user_id', 'id'], 'orders_tenant_user_id_index');
            $t->index(['tenant_id', 'status', 'id'], 'orders_tenant_status_id_index');
        });
        Schema::table('order_items', function (Blueprint $t) {
            $t->index('order_id', 'order_items_order_id_index');
            $t->index('product_id', 'order_items_product_id_index');
        });
        Schema::table('order_status_histories', fn (Blueprint $t) => $t->index('order_id', 'order_status_histories_order_id_index'));
        Schema::table('inventory_movements', fn (Blueprint $t) => $t->index(['tenant_id', 'product_id', 'id'], 'inventory_movements_tenant_product_index'));
        Schema::table('activity_logs', fn (Blueprint $t) => $t->index(['tenant_id', 'id'], 'activity_logs_tenant_id_index'));
        Schema::table('payments', fn (Blueprint $t) => $t->index(['tenant_id', 'status'], 'payments_tenant_status_index'));
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $t) => $t->dropIndex('products_tenant_active_name_index'));
        Schema::table('orders', function (Blueprint $t) {
            $t->dropIndex('orders_tenant_user_id_index');
            $t->dropIndex('orders_tenant_status_id_index');
        });
        Schema::table('order_items', function (Blueprint $t) {
            $t->dropIndex('order_items_order_id_index');
            $t->dropIndex('order_items_product_id_index');
        });
        Schema::table('order_status_histories', fn (Blueprint $t) => $t->dropIndex('order_status_histories_order_id_index'));
        Schema::table('inventory_movements', fn (Blueprint $t) => $t->dropIndex('inventory_movements_tenant_product_index'));
        Schema::table('activity_logs', fn (Blueprint $t) => $t->dropIndex('activity_logs_tenant_id_index'));
        Schema::table('payments', fn (Blueprint $t) => $t->dropIndex('payments_tenant_status_index'));
    }
};
