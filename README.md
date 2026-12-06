# SaaS Pedidos — backend multitenant con Laravel y PostgreSQL

Caso práctico de la Unidad 3: **desarrollo integral del backend para procesar flujos de trabajo específicos** (procesamiento de pedidos) en una arquitectura **SaaS multitenant**.

Es la versión en Laravel del proyecto [`saas-pedidos-api`](https://github.com/skayalvaradorodriguez-coder/saas-pedidos-api) (FastAPI): las mismas tiendas (`tienda-norte`, `tienda-sur`) y los mismos clientes, ahora con base de datos relacional, ORM, middlewares de seguridad, vistas, colas y pruebas automáticas.

| Tecnología | Versión / uso |
|---|---|
| Laravel | 12 (PHP 8.4) — API REST + vistas Blade (MVC) |
| PostgreSQL | 16 — integridad referencial, CHECK, índices, **Row Level Security** |
| Laravel Sanctum | 4 — tokens Bearer con claims de tienda, rol y alcances (scopes) |
| Laravel Queues | worker en su propio contenedor — notificaciones y facturas PDF |
| DomPDF | facturas PDF generadas en segundo plano |
| Docker Compose | 3 contenedores: `saas-app` (8080), `saas-queue`, `saas-db` (5434) |

---

## 1. Cómo se cubre cada tema de la unidad

### Tema 1 — Patrones arquitectónicos MVC/MVT y configuración de entornos

| Concepto | Dónde está |
|---|---|
| **Modelo** (lógica y acceso a datos) | `app/Models/*` (Eloquent) y `app/Services/*` (reglas de negocio) |
| **Vista** (interfaz de usuario) | `resources/views/**` — 25 plantillas Blade (cliente, administrador, PDF y documentación) |
| **Controlador** (intermediario) | `app/Http/Controllers/Web/*` (devuelven vistas) y `app/Http/Controllers/Api/*` (devuelven JSON) |
| API desacoplada (variante moderna del MVC) | `routes/api.php` — mismo modelo, salida JSON para un frontend SPA, Bruno o Postman |
| Documentación viva (OpenAPI / Swagger) | `public/openapi.yaml` + vista `/docs` |
| Entorno ágil y reproducible | `Dockerfile`, `docker-compose.yml`, `composer.lock`, `scripts/*.ps1` |

**Vistas del cliente** (`/{tienda}`):
- catálogo con filtro por categoría y búsqueda;
- detalle de producto con productos relacionados;
- carrito separado por tienda;
- checkout con dirección de envío;
- *Mis pedidos*;
- detalle del pedido con pago, historial de estados y factura PDF;
- notificaciones;
- login y registro.

**Vistas del administrador** (`/{tienda}/admin`):
- panel con métricas;
- pedidos, con filtros y botones para avanzar el estado;
- detalle del pedido con bitácora;
- productos, con alta, edición y categorías;
- kardex de inventario.

### Tema 2 — Modelado avanzado, migraciones y ORM para estructuras relacionales complejas

17 migraciones versionadas en `database/migrations`. La de índices es la última, para poder medir el rendimiento antes y después con `migrate:rollback --step=1`.

| Relación Eloquent | Ejemplo en el proyecto |
|---|---|
| 1:N `hasMany` / `belongsTo` | Tenant → Users, Products, Orders · Order → Items, Payments, StatusHistory |
| 1:1 `hasOne` | Order → ShippingAddress · Order → successfulPayment (con condición) |
| N:M `belongsToMany` (tabla puente) | Product ↔ Category (`category_product`) · **User ↔ Role (`role_user`)** |
| N:M con columnas extra en el pivote | Order ↔ Product a través de `order_items` (`quantity`, `unit_price`, `subtotal`) |
| `hasManyThrough` | Tenant → OrderItems a través de Orders (unidades vendidas por tienda) |
| Polimórfica `morphMany` / `morphTo` | ActivityLog → subject (Order **o** Product) |
| Agregados | `withCount`, `withSum` con alias y restricciones, `whereHas`, `groupBy` (panel de administración) |
| Global scope | `TenantScope`: toda consulta se filtra por la tienda activa |

Restricciones en PostgreSQL:
- claves foráneas;
- `CHECK` (stock ≥ 0, estados válidos, montos > 0);
- únicos compuestos: `(tenant_id, sku)`, `(tenant_id, email)`, `(order_id, product_id, type)`;
- índice único parcial: un solo pago aprobado por pedido.

```mermaid
erDiagram
    TENANTS ||--o{ USERS : tiene
    TENANTS ||--o{ PRODUCTS : vende
    TENANTS ||--o{ CATEGORIES : organiza
    TENANTS ||--o{ ORDERS : recibe
    USERS }o--o{ ROLES : "role_user"
    PRODUCTS }o--o{ CATEGORIES : "category_product"
    USERS ||--o{ ORDERS : realiza
    ORDERS ||--|{ ORDER_ITEMS : contiene
    PRODUCTS ||--o{ ORDER_ITEMS : "aparece en"
    ORDERS ||--o| SHIPPING_ADDRESSES : "se envía a"
    ORDERS ||--o{ PAYMENTS : "se paga con"
    ORDERS ||--o{ ORDER_STATUS_HISTORIES : "cambia de estado"
    PRODUCTS ||--o{ INVENTORY_MOVEMENTS : kardex
    ORDERS ||--o{ ACTIVITY_LOGS : "bitácora (morph)"
    PRODUCTS ||--o{ ACTIVITY_LOGS : "bitácora (morph)"
```

### Tema 3 — Middlewares para autenticación, autorización y aislamiento multitenant

Este es el "Algoritmo Middleware Multitenant" de la clase, implementado en orden:

```
Petición ─► IdentifyTenant ─► auth:sanctum ─► EnsureTenantMember ─► abilities:<scope> ─► role:admin ─► Controlador
            (tienda + BD)     (¿quién eres?)   (¿es de esta tienda?)  (¿qué puede hacer?)  (RBAC)
```

1. **`IdentifyTenant`** (`app/Http/Middleware`) lee la tienda de la URL (`/tienda-norte/...`). Si no existe o está inactiva responde **404**. Si existe:
   - la guarda en `TenantManager`;
   - inyecta el contexto en la base: `set_config('app.tenant_id', …)`.
2. **`auth:sanctum`** valida el token Bearer del header (**401** si falta).
3. **`EnsureTenantMember`** extrae del token el claim `tenant:<id>` y lo compara con la tienda de la URL. Un token o una sesión de otra tienda recibe **403**.
4. **`abilities:pedidos:crear`, …** son los alcances del token, equivalentes a los scopes de OAuth2 (**403**). Salen de los roles del usuario (`roles.abilities`).
5. **`role:admin`** (`EnsureRole`) aplica el control de acceso por roles con la tabla puente `role_user` (**403**). Las políticas (`OrderPolicy`) completan la autorización por registro, por ejemplo "solo el dueño ve su pedido".

**Aislamiento de datos en dos capas:**
- **Capa 1, Eloquent:**
  - el trait `App\Models\Concerns\BelongsToTenant` añade el global scope `WHERE tenant_id = ?`;
  - completa `tenant_id` al crear un registro;
  - impide guardar registros de otra tienda.
- **Capa 2, PostgreSQL:** Row Level Security en `products`, `categories`, `orders`, `payments`, `inventory_movements` y `activity_logs`. Aunque una consulta olvide el filtro (`DB::table('products')->get()`), la base solo devuelve las filas de la tienda activa (`tests/Feature/TenantIsolationTest::test_capa_2_row_level_security_de_postgresql`).

| Matriz de alcances | cliente | admin |
|---|---|---|
| productos:leer | ✓ | ✓ |
| pedidos:leer / crear / pagar / cancelar | ✓ (solo los suyos) | ✓ (toda su tienda) |
| pedidos:gestionar (procesar, enviar) | ✗ | ✓ |
| productos:gestionar, reportes:leer | ✗ | ✓ |

---

## 2. Flujo del negocio (caso práctico)

```
POST /pedidos ─► validar inventario (SELECT … FOR UPDATE) ─► pago ─► Eloquent actualiza ─► job: notificación + factura PDF
```

**Máquina de estados** (`app/Enums/OrderStatus.php`):

```
pendiente ──► pagado ──► procesando ──► enviado
    │            │            │
    └────────────┴────────────┴──────► cancelado   (repone stock UNA vez y reembolsa el pago)
```

- **Transacciones ACID:**
  - los productos se bloquean con `lockForUpdate()` en orden de id;
  - si falta stock, se hace rollback completo y se responde **409**;
  - el comando `php artisan pedidos:concurrencia` lanza pedidos simultáneos y comprueba que nunca se vende de más.
- **Pago simulado:** el `PaymentGateway` (interfaz) lo inyecta el Service Container como `SimulatedPaymentGateway`.
  - `4111 1111 1111 1111` se aprueba;
  - `4000 0000 0000 0002` se rechaza con **402**, y el intento queda registrado;
  - solo se guardan los 4 últimos dígitos.
- **Cancelación:** se puede cancelar desde pendiente, pagado o procesando. Repone el stock una sola vez, garantizado por el bloqueo, `stock_restored_at` y un índice único, y además reembolsa el pago aprobado. El cliente solo cancela mientras el pedido está *pendiente* o *pagado*.
- **Colas:** `PedidoActualizado` (notificación por base de datos y correo) y `GenerarFacturaPdf` (job). Las procesa el contenedor `saas-queue`. La respuesta HTTP no espera.

### API REST (prefijo `/api/{tienda}`)

| Método | Ruta | Descripción |
|---|---|---|
| POST | `/login`, `/register` | Token con claims de tienda, rol y alcances |
| GET | `/productos`, `/productos/{id}` | Catálogo de la tienda |
| POST | `/pedidos` | Crear transacción |
| GET | `/pedidos/{id}` | Leer detalle |
| PUT | `/pedidos/{id}/estado` | Avanzar flujo (`procesando`, `enviado`) o `cancelado` |
| GET | `/pedidos` | Listar (cliente: los suyos; admin: los de su tienda) |
| POST | `/pedidos/{id}/pago` | Pagar (pendiente → pagado) |
| GET | `/pedidos/{id}/factura` | Factura PDF generada por el job |
| GET | `/notificaciones` | Notificaciones enviadas por la cola |
| GET | `/productos/{id}/movimientos`, `/admin/dashboard` | Solo admin |

La documentación interactiva completa está en **http://localhost:8080/docs** (Swagger UI) y las mismas 27 pruebas manuales están en dos formatos: **Bruno** (`bruno/saas-pedidos`) y **Postman** (`postman/SaaS-Pedidos.postman_collection.json`, se importa con *Import* y se ejecuta en orden con el *Collection Runner*).

---

## 3. Ejecutar el proyecto

Requisito: Docker Desktop abierto ("Engine running").

```powershell
cd C:\saas-pedidos-laravel
powershell -ExecutionPolicy Bypass -File .\scripts\ejecutar-todo.ps1
```

Ese script hace todo en orden y deja las evidencias en `resultados\`:
- prepara Laravel la primera vez;
- construye y levanta los contenedores;
- corre las pruebas y la prueba de concurrencia;
- mide los arranques y la API antes y después de la optimización;
- ejecuta la demostración.

Comandos manuales, al estilo de la clase:

```powershell
powershell -ExecutionPolicy Bypass -File .\scripts\preparar-proyecto.ps1   # solo la primera vez
docker compose up -d --build
docker compose exec -T app php artisan test
docker compose exec -T app php artisan route:list --path=api
docker compose exec -T app php artisan migrate:fresh --seed --force        # reiniciar los datos
docker compose logs -f queue                                               # ver el worker de la cola
docker compose exec -T db psql -U saas -d saas_pedidos
```

| Dirección | Qué es |
|---|---|
| http://localhost:8080 | Portada con las tiendas |
| http://localhost:8080/tienda-norte | Tienda Norte (color azul) |
| http://localhost:8080/tienda-sur | Tienda Sur (color verde) |
| http://localhost:8080/tienda-norte/admin | Panel del administrador |
| http://localhost:8080/docs | Documentación de la API |

**Usuarios de prueba** (contraseña `password`):

| Tienda | Administrador | Clientes |
|---|---|---|
| tienda-norte | admin@tienda-norte.test | juan@, ana@, luis@tienda-norte.test |
| tienda-sur | admin@tienda-sur.test | maria@, carlos@, sofia@tienda-sur.test |
| ambas | — | compartido@demo.test (mismo email en las dos tiendas, datos distintos) |
| ambas | — | medicion@tienda-norte.test / medicion@tienda-sur.test: cuenta técnica que usan los scripts de medición y concurrencia |

## 4. Pruebas automáticas

`docker compose exec -T app php artisan test` usa la base separada `saas_pedidos_test`. Si la configuración apuntara a la base de la demo, la prueba se detiene antes de borrar nada (`tests/TestCase.php`).

| Archivo | Qué comprueba |
|---|---|
| `TenantIsolationTest` | 404 de tienda, 401/403, claims y alcances del token, global scope, **RLS**, RBAC |
| `OrderApiTest` | Flujo completo de estados, pagos aprobados y rechazados, reembolso, 409, jobs y notificaciones, factura PDF |
| `WebViewsTest` | Vistas Blade de cliente y admin, carrito por tienda, checkout, pago, factura, notificaciones |
| `OrmRelationsTest` | belongsToMany (incluye roles), pivote con columnas, hasOne, hasManyThrough, morph, withSum, ausencia de N+1 |
| `Unit/*` | Matriz completa de 25 transiciones y cálculo de dinero en centavos |

Los resultados reales de cada ejecución quedan en `resultados\pruebas.txt`, `concurrencia.txt`, `comparacion-optimizacion.md`, `arranque.json` y `demo.txt`.
