<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Pagos de los pedidos (procesamiento seguro del pago, simulado). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('method', 20);               // tarjeta | transferencia | efectivo
            $table->decimal('amount', 12, 2);
            $table->string('status', 20);               // aprobado | rechazado | reembolsado
            $table->string('reference', 40)->unique();  // código de la transacción
            $table->string('card_last4', 4)->nullable(); // nunca se guarda el número completo
            $table->string('failure_reason', 120)->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamps();
            $table->index(['order_id', 'status']);
        });

        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_method_check CHECK (method IN ('tarjeta','transferencia','efectivo'))");
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_status_check CHECK (status IN ('aprobado','rechazado','reembolsado'))");
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_amount_positive CHECK (amount > 0)');
        // Un pedido puede tener varios intentos rechazados, pero UN solo pago aprobado/reembolsado.
        DB::statement("CREATE UNIQUE INDEX payments_one_success_per_order ON payments (order_id) WHERE status IN ('aprobado','reembolsado')");
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
