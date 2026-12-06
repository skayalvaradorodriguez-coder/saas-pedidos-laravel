<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Models\Tenant;
use App\Support\Tenancy\TenantManager;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Lanza muchas solicitudes POST /api/{tienda}/pedidos AL MISMO TIEMPO contra el servidor real
 * para un producto con poco stock y comprueba que nunca se vende de más.
 *
 *   docker compose exec app php artisan pedidos:concurrencia --tienda=tienda-norte --solicitudes=30 --stock=5
 */
class PruebaConcurrencia extends Command
{
    protected $signature = 'pedidos:concurrencia
        {--tienda=tienda-norte : Slug de la tienda (tenant)}
        {--solicitudes=30 : Número de pedidos simultáneos}
        {--stock=5 : Stock inicial del producto de prueba}
        {--cantidad=1 : Unidades por pedido}
        {--url=http://127.0.0.1:8000 : URL base del servidor}';

    protected $description = 'Prueba de concurrencia: pedidos simultáneos no deben vender stock inexistente';

    public function handle(): int
    {
        $requests = max(1, (int) $this->option('solicitudes'));
        $stock = max(0, (int) $this->option('stock'));
        $qty = max(1, (int) $this->option('cantidad'));
        $url = rtrim((string) $this->option('url'), '/');

        $tenant = Tenant::where('slug', (string) $this->option('tienda'))->first();
        // Cuenta técnica del seeder (medicion@<tienda>.test) para no mezclar con los clientes de la demo.
        $user = $tenant ? User::where('tenant_id', $tenant->id)->where('email', "medicion@{$tenant->slug}.test")->first() : null;
        if (! $user) {
            $this->error('No existe la tienda o no tiene clientes. Ejecuta primero el seed.');

            return self::FAILURE;
        }
        // Activa la tienda: el producto se crea con su tenant_id (trait BelongsToTenant).
        app(TenantManager::class)->set($tenant);

        $product = Product::create([
            'sku' => 'CONC-'.now()->format('YmdHisv'),
            'name' => 'Producto prueba de concurrencia',
            'description' => 'Creado por pedidos:concurrencia',
            'price' => '1.00',
            'stock' => $stock,
            'active' => true,
        ]);

        $token = $user->issueTenantToken("prueba-concurrencia")->plainTextToken;

        $this->info("Producto {$product->sku} (id {$product->id}) con stock {$stock}.");
        $this->info("Enviando {$requests} pedidos simultáneos de {$qty} unidad(es) a {$url}/api/{$tenant->slug}/pedidos como {$user->email} ...");

        $start = hrtime(true);
        $endpoint = "{$url}/api/{$tenant->slug}/pedidos";
        $responses = Http::pool(function (Pool $pool) use ($requests, $endpoint, $token, $product, $qty) {
            $calls = [];
            for ($i = 0; $i < $requests; $i++) {
                $calls[] = $pool->as("r{$i}")
                    ->withToken($token)
                    ->acceptJson()
                    ->timeout(60)
                    ->post($endpoint, ['items' => [['product_id' => $product->id, 'quantity' => $qty]]]);
            }

            return $calls;
        });
        $elapsedMs = (hrtime(true) - $start) / 1_000_000;

        $byStatus = [];
        foreach ($responses as $response) {
            $code = $response instanceof \Throwable ? 'error' : (string) $response->status();
            $byStatus[$code] = ($byStatus[$code] ?? 0) + 1;
        }
        ksort($byStatus);

        $finalStock = (int) Product::whereKey($product->id)->value('stock');
        $sold = (int) DB::table('order_items')->where('product_id', $product->id)->sum('quantity');
        $created = (int) DB::table('order_items')->where('product_id', $product->id)->distinct()->count('order_id');
        $expectedSuccess = min($requests, intdiv($stock, $qty));

        $this->table(['Código HTTP', 'Respuestas'], collect($byStatus)->map(fn ($n, $c) => [$c, $n])->values()->all());
        $this->table(['Comprobación', 'Valor'], [
            ['Tiempo total del lote', number_format($elapsedMs, 1).' ms'],
            ['Pedidos creados (201)', $byStatus['201'] ?? 0],
            ['Rechazados por stock (409)', $byStatus['409'] ?? 0],
            ['Pedidos creados esperados', $expectedSuccess],
            ['Unidades vendidas según order_items', $sold],
            ['Stock inicial', $stock],
            ['Stock final', $finalStock],
            ['Stock inicial = vendido + final', ($stock === $sold + $finalStock) ? 'sí' : 'NO'],
        ]);

        $ok = ($byStatus['201'] ?? 0) === $expectedSuccess
            && $created === $expectedSuccess
            && $finalStock >= 0
            && $stock === $sold + $finalStock
            && (($byStatus['201'] ?? 0) + ($byStatus['409'] ?? 0)) === $requests;

        // El producto de prueba se desactiva para que no aparezca en el catálogo ni en "stock bajo".
        Product::whereKey($product->id)->update(['active' => false]);

        $ok
            ? $this->info('RESULTADO: CORRECTO — no se vendieron unidades inexistentes.')
            : $this->error('RESULTADO: FALLO — revisar la tabla anterior.');

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
