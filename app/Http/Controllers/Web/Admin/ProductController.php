<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Support\Tenancy\TenantManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function __construct(private readonly TenantManager $tenants) {}

    public function index(Request $request): View
    {
        $request->validate(['q' => ['nullable', 'string', 'max:100']]);

        $products = Product::query()
            ->with('categories:id,name')
            ->withSum('orderItems as units_sold', 'quantity')
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.$request->string('q').'%';
                $q->where(fn ($w) => $w->where('name', 'ilike', $term)->orWhere('sku', 'ilike', $term));
            })
            ->orderBy('name')->orderBy('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.products.index', ['products' => $products, 'search' => $request->string('q')->toString()]);
    }

    public function create(): View
    {
        return view('admin.products.form', [
            'product' => new Product(['active' => true, 'stock' => 0]),
            'categories' => Category::query()->orderBy('name')->get(),
            'selected' => [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $product = DB::transaction(function () use ($data, $request) {
            $product = Product::create($data);               // tenant_id lo completa BelongsToTenant
            $product->categories()->sync($data['categories'] ?? []);   // pivote category_product

            if ($product->stock > 0) {
                $product->movements()->create([
                    'type' => InventoryMovement::TYPE_ADJUSTMENT,
                    'quantity' => $product->stock,
                    'stock_before' => 0,
                    'stock_after' => $product->stock,
                ]);
            }
            ActivityLog::record($product, 'producto.creado', "Producto {$product->sku} creado", [], $request->user()->id);

            return $product;
        });

        return redirect()->route('admin.products.index')->with('success', "Producto {$product->sku} creado.");
    }

    public function edit(Product $product): View
    {
        return view('admin.products.form', [
            'product' => $product,
            'categories' => Category::query()->orderBy('name')->get(),
            'selected' => $product->categories()->pluck('categories.id')->all(),
        ]);
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $data = $this->validated($request, $product);

        DB::transaction(function () use ($data, $product, $request) {
            // Bloqueo para que el ajuste de stock no choque con un pedido simultáneo.
            $locked = Product::query()->whereKey($product->id)->lockForUpdate()->firstOrFail();
            $before = $locked->stock;

            $locked->fill($data)->save();
            $changes = $locked->getChanges();
            $locked->categories()->sync($data['categories'] ?? []);

            if ($locked->stock !== $before) {
                $locked->movements()->create([
                    'type' => InventoryMovement::TYPE_ADJUSTMENT,
                    'quantity' => $locked->stock - $before,
                    'stock_before' => $before,
                    'stock_after' => $locked->stock,
                ]);
            }

            unset($changes['updated_at']);
            ActivityLog::record($locked, 'producto.actualizado', "Producto {$locked->sku} actualizado", ['cambios' => array_keys($changes)], $request->user()->id);
        });

        return redirect()->route('admin.products.index')->with('success', "Producto {$product->sku} actualizado.");
    }

    public function kardex(Product $product): View
    {
        $movements = $product->movements()->latest('id')->paginate(25);

        return view('admin.products.kardex', compact('product', 'movements'));
    }

    private function validated(Request $request, ?Product $product = null): array
    {
        $tenantId = $this->tenants->id();

        $data = $request->validate([
            'sku' => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9-]+$/', Rule::unique('products')->where('tenant_id', $tenantId)->ignore($product?->id)],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'price' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'stock' => ['required', 'integer', 'min:0', 'max:10000000'],
            'active' => ['nullable', 'boolean'],
            'categories' => ['nullable', 'array'],
            // Solo categorías de ESTA tienda.
            'categories.*' => ['integer', Rule::exists('categories', 'id')->where('tenant_id', $tenantId)],
        ], ['sku.regex' => 'El SKU solo admite mayúsculas, números y guiones.', 'sku.unique' => 'Ese SKU ya existe en esta tienda.']);

        $data['active'] = $request->boolean('active');

        return $data;
    }
}
