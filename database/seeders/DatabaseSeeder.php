<?php

namespace Database\Seeders;

use App\Enums\OrderStatus;
use App\Models\Product;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\OrderService;
use App\Support\Tenancy\TenantManager;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Datos de demostración para DOS tiendas (tenants), igual que en saas-pedidos-api:
 *   tienda-norte → Juan Pérez, Ana Gómez, Luis Martínez
 *   tienda-sur   → María López, Carlos Ruiz, Sofía Torres
 * Idempotente: si ya hay tiendas, no hace nada (el contenedor lo ejecuta en cada arranque).
 * Para reiniciar: docker compose exec app php artisan migrate:fresh --seed --force
 *
 * Volumen por tienda: ~25 clientes, 6 categorías, ~1 000 productos, ~1 200 pedidos históricos
 * con líneas, dirección de envío e historial de estados. Más unos pedidos "en curso" creados con
 * OrderService (descuentan stock real y dejan bitácora) para que el panel tenga acciones pendientes.
 */
class DatabaseSeeder extends Seeder
{
    private const GENERATED_PRODUCTS = 1000;
    private const FILLER_CUSTOMERS = 20;
    private const HISTORICAL_ORDERS = 1200;

    private int $nextOrderId = 0;

    private const TENANTS = [
        'tienda-norte' => [
            'name' => 'Tienda Norte', 'plan' => 'pro', 'color' => '#2563eb', 'city' => 'Quito',
            'clients' => [['Juan Pérez', 'juan'], ['Ana Gómez', 'ana'], ['Luis Martínez', 'luis']],
            'categories' => ['Computadoras', 'Periféricos', 'Almacenamiento', 'Audio', 'Redes', 'Accesorios'],
            'catalog' => [
                // sku, nombre, precio, stock, categorías (índices)
                ['LAP-001', 'Laptop 14" Ryzen 5, 16 GB RAM', '689.00', 15, [0]],
                ['MON-001', 'Monitor 24" IPS Full HD', '159.99', 25, [0, 1]],
                ['MOU-001', 'Mouse inalámbrico ergonómico', '18.50', 120, [1]],
                ['TEC-001', 'Teclado mecánico RGB', '54.00', 40, [1]],
                ['AUD-001', 'Audífonos con micrófono USB', '35.75', 60, [3, 1]],
                ['SSD-001', 'SSD NVMe 1 TB', '74.90', 50, [2]],
                ['RTR-001', 'Router Wi-Fi 6 doble banda', '89.00', 18, [4]],
                ['HUB-001', 'Hub USB-C 7 en 1', '27.30', 70, [5]],
                ['IMP-001', 'Impresora multifunción Wi-Fi', '129.00', 4, [1]],
            ],
        ],
        'tienda-sur' => [
            'name' => 'Tienda Sur', 'plan' => 'basico', 'color' => '#059669', 'city' => 'Guayaquil',
            'clients' => [['María López', 'maria'], ['Carlos Ruiz', 'carlos'], ['Sofía Torres', 'sofia']],
            'categories' => ['Oficina', 'Papelería', 'Hogar', 'Cocina', 'Limpieza', 'Organización'],
            'catalog' => [
                ['SIL-001', 'Silla ergonómica de oficina', '149.00', 12, [0]],
                ['ESC-001', 'Escritorio de melamina 120 cm', '119.50', 8, [0, 2]],
                ['CUA-001', 'Pack 5 cuadernos universitarios', '9.90', 200, [1]],
                ['BOL-001', 'Caja de 50 bolígrafos azules', '12.40', 150, [1]],
                ['LAM-001', 'Lámpara LED de escritorio', '24.99', 45, [0, 2]],
                ['CAF-001', 'Cafetera de goteo 12 tazas', '39.00', 30, [3]],
                ['ORG-001', 'Organizador de cajones x6', '15.75', 80, [5, 2]],
                ['DET-001', 'Detergente líquido 3 L', '8.60', 3, [4]],
                ['TRI-001', 'Trituradora de papel', '79.00', 10, [0]],
            ],
        ],
    ];

    public function run(): void
    {
        if (Tenant::query()->exists()) {
            $this->command?->info('La base ya tiene datos: se omite el seed.');

            return;
        }

        mt_srand(42); // datos reproducibles
        $hash = Hash::make('password');
        Role::syncDefaults();
        $roleIds = Role::query()->pluck('id', 'slug');
        $tenants = app(TenantManager::class);

        foreach (self::TENANTS as $slug => $cfg) {
            $tenant = Tenant::create([
                'slug' => $slug, 'name' => $cfg['name'], 'plan' => $cfg['plan'], 'primary_color' => $cfg['color'], 'active' => true,
            ]);

            DB::transaction(function () use ($tenant, $cfg, $hash, $roleIds) {
                $now = now();
                $admin = $this->user($tenant, 'Administrador '.$cfg['name'], "admin@{$tenant->slug}.test", Role::ADMIN, $hash);
                $clients = [];
                foreach ($cfg['clients'] as [$name, $alias]) {
                    $clients[] = $this->user($tenant, $name, "{$alias}@{$tenant->slug}.test", Role::CLIENTE, $hash);
                }
                // Mismo email en ambas tiendas: demuestra que el email es único POR tienda.
                $this->user($tenant, 'Cliente compartido ('.$cfg['name'].')', 'compartido@demo.test', Role::CLIENTE, $hash);
                // Cuenta técnica para los scripts de medición y concurrencia (no ensucia los datos de Juan/María).
                $this->user($tenant, 'Usuario de mediciones', "medicion@{$tenant->slug}.test", Role::CLIENTE, $hash);
                $fillers = $this->fillerCustomers($tenant, $hash, $now);
                DB::table('role_user')->insert(array_map(fn ($id) => ['role_id' => $roleIds[Role::CLIENTE], 'user_id' => $id, 'created_at' => $now], $fillers));

                $categoryIds = $this->categories($tenant, $cfg['categories'], $now);
                $this->catalog($tenant, $cfg['catalog'], $categoryIds, $now);
                $this->generatedProducts($tenant, $categoryIds, $now);
                $this->historicalOrders($tenant, array_merge(array_map(fn ($u) => $u->id, $clients), $fillers), $admin->id, $cfg['city']);
            });

            // Pedidos en curso, creados con la lógica real (stock, historial y bitácora).
            $tenants->runFor($tenant, fn () => $this->liveOrders($tenant, $cfg));
        }

        foreach (Tenant::query()->withCount(['users', 'products', 'orders'])->get() as $t) {
            $this->command?->info("Seed {$t->slug}: {$t->users_count} usuarios, {$t->products_count} productos, {$t->orders_count} pedidos.");
        }
    }

    private function user(Tenant $tenant, string $name, string $email, string $role, string $hash): User
    {
        $user = new User(['name' => $name, 'email' => $email]);
        $user->password = $hash; // ya viene hasheado (el cast "hashed" no lo vuelve a hashear)
        $user->tenant_id = $tenant->id;
        $user->email_verified_at = now();
        $user->saveQuietly();
        $user->assignRole($role);   // tabla puente role_user

        return $user;
    }

    /** @return list<int> */
    private function fillerCustomers(Tenant $tenant, string $hash, $now): array
    {
        $first = ['Andrea', 'Bruno', 'Camila', 'Diego', 'Elena', 'Fernando', 'Gabriela', 'Héctor', 'Isabel', 'Jorge'];
        $last = ['Vera', 'Mora', 'Castro', 'Salazar', 'Andrade', 'Paredes', 'Ortiz', 'Cedeño', 'Villacís', 'Zambrano'];
        $rows = [];
        for ($i = 1; $i <= self::FILLER_CUSTOMERS; $i++) {
            $rows[] = [
                'tenant_id' => $tenant->id,
                'name' => $first[mt_rand(0, 9)].' '.$last[mt_rand(0, 9)],
                'email' => sprintf('cliente%03d@%s.test', $i, $tenant->slug),
                'password' => $hash,
                'email_verified_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('users')->insert($rows);

        return DB::table('users')->where('tenant_id', $tenant->id)->where('email', 'like', 'cliente0%')->orderBy('id')->pluck('id')->all();
    }

    /** @return list<int> */
    private function categories(Tenant $tenant, array $names, $now): array
    {
        DB::table('categories')->insert(array_map(fn ($n) => [
            'tenant_id' => $tenant->id, 'name' => $n, 'slug' => str($n)->slug()->toString(), 'created_at' => $now, 'updated_at' => $now,
        ], $names));

        return DB::table('categories')->where('tenant_id', $tenant->id)->orderBy('id')->pluck('id')->all();
    }

    private function catalog(Tenant $tenant, array $catalog, array $categoryIds, $now): void
    {
        // Productos comunes a ambas tiendas (mismo SKU, distinta tienda): demo en clase y mediciones.
        $catalog[] = ['DEMO-001', 'Producto demo en clase (stock 10)', '49.90', 10, [0]];
        $catalog[] = ['ULT-001', 'Última unidad disponible', '6.99', 1, [count($categoryIds) - 1]];
        $catalog[] = ['MED-001', 'Producto de medición A', '10.00', 1000000, [0]];
        $catalog[] = ['MED-002', 'Producto de medición B', '20.00', 1000000, [1]];
        $catalog[] = ['MED-003', 'Producto de medición C', '30.00', 1000000, [2]];
        $catalog[] = ['OLD-001', 'Producto descontinuado (inactivo)', '99.00', 5, [0], false];

        foreach ($catalog as $p) {
            $id = DB::table('products')->insertGetId([
                'tenant_id' => $tenant->id, 'sku' => $p[0], 'name' => $p[1],
                'description' => 'Producto del catálogo de '.$tenant->name.'.',
                'price' => $p[2], 'stock' => $p[3], 'active' => $p[5] ?? true,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('category_product')->insert(array_map(fn ($i) => [
                'category_id' => $categoryIds[$i], 'product_id' => $id, 'created_at' => $now, 'updated_at' => $now,
            ], $p[4]));
        }
    }

    private function generatedProducts(Tenant $tenant, array $categoryIds, $now): void
    {
        $types = ['Cable', 'Adaptador', 'Cargador', 'Funda', 'Soporte', 'Parlante', 'Lámpara', 'Batería', 'Caja', 'Set', 'Kit', 'Base', 'Estuche', 'Repuesto', 'Bolso'];
        $traits = ['compacto', 'premium', 'básico', 'pro', 'portátil', 'reforzado', 'ultra', 'eco', 'clásico', 'plus'];
        $colors = ['negro', 'blanco', 'gris', 'azul', 'rojo', 'verde'];
        $prefix = strtoupper(substr(str_replace('tienda-', '', $tenant->slug), 0, 1));

        $rows = [];
        for ($i = 1; $i <= self::GENERATED_PRODUCTS; $i++) {
            $rows[] = [
                'tenant_id' => $tenant->id,
                'sku' => sprintf('GEN%s-%05d', $prefix, $i),
                'name' => sprintf('%s %s %s #%d', $types[mt_rand(0, 14)], $traits[mt_rand(0, 9)], $colors[mt_rand(0, 5)], $i),
                'description' => 'Producto generado para pruebas de volumen.',
                'price' => sprintf('%d.%02d', mt_rand(1, 300), mt_rand(0, 99)),
                'stock' => mt_rand(0, 400),
                'active' => mt_rand(1, 100) <= 95,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('products')->insert($chunk);
        }

        $ids = DB::table('products')->where('tenant_id', $tenant->id)->where('sku', 'like', 'GEN%')->orderBy('id')->pluck('id');
        $pivot = [];
        foreach ($ids as $id) {
            $picked = array_unique([mt_rand(0, count($categoryIds) - 1), mt_rand(0, count($categoryIds) - 1)]);
            foreach ($picked as $c) {
                $pivot[] = ['category_id' => $categoryIds[$c], 'product_id' => $id, 'created_at' => $now, 'updated_at' => $now];
            }
        }
        foreach (array_chunk($pivot, 1000) as $chunk) {
            DB::table('category_product')->insert($chunk);
        }
    }

    /**
     * Pedidos históricos (enviados o cancelados, con sus pagos). No modifican el stock actual.
     *
     * @param  list<int>  $customerIds
     */
    private function historicalOrders(Tenant $tenant, array $customerIds, int $adminId, string $city): void
    {
        $this->nextOrderId = (int) DB::table('orders')->max('id');
        $products = DB::table('products')->where('tenant_id', $tenant->id)->where('sku', 'like', 'GEN%')->get(['id', 'name', 'price'])->all();
        $names = DB::table('users')->whereIn('id', $customerIds)->pluck('name', 'id');
        $count = count($products);
        $start = now()->subDays(365);
        $orders = $items = $addresses = $history = $payments = [];

        for ($n = 1; $n <= self::HISTORICAL_ORDERS; $n++) {
            $id = ++$this->nextOrderId;
            $userId = $customerIds[mt_rand(0, count($customerIds) - 1)];
            $createdAt = $start->copy()->addMinutes($n * 420);
            $roll = mt_rand(1, 100);
            // 12 % cancelados (la mitad después de pagar → reembolso); el resto enviados.
            $cancelled = $roll <= 12;
            $cancelledAfterPay = $cancelled && $roll <= 6;
            $totalCents = 0;
            $used = [];

            for ($l = 0, $lines = mt_rand(1, 4); $l < $lines; $l++) {
                $p = $products[mt_rand(0, $count - 1)];
                if (isset($used[$p->id])) {
                    continue;
                }
                $used[$p->id] = true;
                $qty = mt_rand(1, 3);
                $unitCents = (int) round(((float) $p->price) * 100);
                $totalCents += $unitCents * $qty;
                $items[] = [
                    'order_id' => $id, 'product_id' => $p->id, 'product_name' => $p->name, 'unit_price' => $p->price,
                    'quantity' => $qty, 'subtotal' => sprintf('%d.%02d', intdiv($unitCents * $qty, 100), ($unitCents * $qty) % 100),
                    'created_at' => $createdAt, 'updated_at' => $createdAt,
                ];
            }

            $orders[] = [
                'id' => $id, 'tenant_id' => $tenant->id, 'user_id' => $userId,
                'status' => $cancelled ? 'cancelado' : 'enviado',
                'total' => sprintf('%d.%02d', intdiv($totalCents, 100), $totalCents % 100),
                'paid_at' => (! $cancelled || $cancelledAfterPay) ? $createdAt->copy()->addMinutes(20) : null,
                'processing_at' => $cancelled ? null : $createdAt->copy()->addHours(3),
                'shipped_at' => $cancelled ? null : $createdAt->copy()->addDay(),
                'cancelled_at' => $cancelled ? $createdAt->copy()->addHours(2) : null,
                'stock_restored_at' => $cancelled ? $createdAt->copy()->addHours(2) : null,
                'invoice_path' => null,
                'created_at' => $createdAt, 'updated_at' => $createdAt,
            ];

            $addresses[] = [
                'order_id' => $id, 'recipient' => $names[$userId], 'address' => 'Av. Principal '.mt_rand(100, 9999),
                'city' => $city, 'phone' => '09'.mt_rand(10000000, 99999999), 'created_at' => $createdAt, 'updated_at' => $createdAt,
            ];

            if (! $cancelled || $cancelledAfterPay) {
                $payments[] = [
                    'tenant_id' => $tenant->id, 'order_id' => $id, 'method' => ['tarjeta', 'transferencia'][mt_rand(0, 1)],
                    'amount' => sprintf('%d.%02d', intdiv($totalCents, 100), $totalCents % 100),
                    'status' => $cancelledAfterPay ? 'reembolsado' : 'aprobado',
                    'reference' => sprintf('HIST-%s-%06d', strtoupper(substr($tenant->slug, 7, 1)), $id),
                    'card_last4' => null, 'failure_reason' => null,
                    'refunded_at' => $cancelledAfterPay ? $createdAt->copy()->addHours(2) : null,
                    'created_at' => $createdAt->copy()->addMinutes(20), 'updated_at' => $createdAt->copy()->addMinutes(20),
                ];
            }

            $steps = match (true) {
                $cancelledAfterPay => [[null, 'pendiente', $userId, 0], ['pendiente', 'pagado', $userId, 0.3], ['pagado', 'cancelado', $userId, 2]],
                $cancelled => [[null, 'pendiente', $userId, 0], ['pendiente', 'cancelado', $userId, 2]],
                default => [[null, 'pendiente', $userId, 0], ['pendiente', 'pagado', $userId, 0.3], ['pagado', 'procesando', $adminId, 3], ['procesando', 'enviado', $adminId, 24]],
            };
            foreach ($steps as [$from, $to, $by, $hours]) {
                $history[] = ['order_id' => $id, 'from_status' => $from, 'to_status' => $to, 'changed_by' => $by, 'comment' => null, 'created_at' => $createdAt->copy()->addMinutes((int) ($hours * 60))];
            }
        }

        foreach (['orders' => $orders, 'order_items' => $items, 'shipping_addresses' => $addresses, 'order_status_histories' => $history, 'payments' => $payments] as $table => $rows) {
            foreach (array_chunk($rows, 1000) as $chunk) {
                DB::table($table)->insert($chunk);
            }
        }

        // Los ids se asignaron a mano: se actualiza la secuencia antes de crear pedidos con Eloquent.
        DB::statement("SELECT setval(pg_get_serial_sequence('orders', 'id'), (SELECT MAX(id) FROM orders))");
    }

    /** Pedidos recientes en distintos estados, creados con OrderService. */
    private function liveOrders(Tenant $tenant, array $cfg): void
    {
        $service = app(OrderService::class);
        $admin = User::where('tenant_id', $tenant->id)->whereHas('roles', fn ($q) => $q->where('slug', Role::ADMIN))->first();
        $clients = User::where('tenant_id', $tenant->id)->whereIn('email', array_map(fn ($c) => "{$c[1]}@{$tenant->slug}.test", $cfg['clients']))->orderBy('id')->get()->values();
        $bySku = Product::query()->whereIn('sku', array_column($cfg['catalog'], 0))->pluck('id', 'sku');
        $skus = array_column($cfg['catalog'], 0);
        $plan = [
            // [cliente, [[índice de sku, cantidad]...], estado final]
            [0, [[2, 2], [7, 1]], OrderStatus::Pendiente],
            [0, [[1, 1]], OrderStatus::Pagado],
            [1, [[3, 1], [4, 2]], OrderStatus::Pendiente],
            [1, [[5, 1]], OrderStatus::Procesando],
            [2, [[6, 1], [2, 3]], OrderStatus::Enviado],
            [2, [[7, 2]], OrderStatus::Cancelado],
        ];

        foreach ($plan as [$c, $lines, $final]) {
            $client = $clients[$c];
            $order = $service->create(
                $client,
                array_map(fn ($l) => ['product_id' => $bySku[$skus[$l[0]]], 'quantity' => $l[1]], $lines),
                ['recipient' => $client->name, 'address' => 'Calle '.mt_rand(1, 99).' y Av. '.mt_rand(1, 20), 'city' => $cfg['city'], 'phone' => '09'.mt_rand(10000000, 99999999)],
            );

            if (in_array($final, [OrderStatus::Pagado, OrderStatus::Procesando, OrderStatus::Enviado], true)) {
                $order = $service->pay($order, $client, 'tarjeta', '4111111111111111');
            }
            if (in_array($final, [OrderStatus::Procesando, OrderStatus::Enviado], true)) {
                $order = $service->transition($order, OrderStatus::Procesando, $admin);
            }
            if ($final === OrderStatus::Enviado) {
                $order = $service->transition($order, OrderStatus::Enviado, $admin, 'Entregado a Servientrega');
            }
            if ($final === OrderStatus::Cancelado) {
                $service->cancel($order, $client, 'El cliente se arrepintió');
            }
        }
    }
}
