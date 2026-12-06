<?php

namespace App\Jobs;

use App\Models\ActivityLog;
use App\Models\Order;
use App\Models\Tenant;
use App\Support\Tenancy\TenantManager;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Storage;

/**
 * Background job: genera la factura PDF de un pedido pagado ("Background Jobs y Colas", T4).
 * El worker no tiene solicitud HTTP, así que el job activa la tienda explícitamente con
 * TenantManager::runFor (global scope + RLS) antes de leer los datos.
 */
class GenerarFacturaPdf implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $orderId, public readonly int $tenantId) {}

    public function handle(TenantManager $tenants): void
    {
        $tenant = Tenant::query()->findOrFail($this->tenantId);

        $tenants->runFor($tenant, function (Tenant $tenant) {
            $order = Order::query()
                ->with(['user:id,name,email', 'items', 'shippingAddress', 'successfulPayment'])
                ->findOrFail($this->orderId);

            $path = "facturas/{$tenant->slug}/factura-{$order->id}.pdf";
            $pdf = Pdf::loadView('pdf.factura', ['order' => $order, 'tenant' => $tenant])->setPaper('a4');
            Storage::disk('local')->put($path, $pdf->output());

            $order->forceFill(['invoice_path' => $path])->saveQuietly();
            ActivityLog::record($order, 'factura.generada', "Factura PDF del pedido #{$order->id} generada", ['archivo' => $path], $order->user_id);
        });
    }
}
