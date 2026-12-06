<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Support\QueryOptimizations;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProductController extends Controller
{
    /** GET /api/{tenant}/products?q=&category=&per_page= — solo productos de la tienda (global scope). */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:80'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.config('pedidos.paginacion.productos_maximo')],
        ]);

        $query = Product::query()->active()
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.$request->string('q').'%';
                $q->where(fn ($w) => $w->where('name', 'ilike', $term)->orWhere('sku', 'ilike', $term));
            })
            // whereHas sobre belongsToMany: productos de una categoría.
            ->when($request->filled('category'), fn ($q) => $q->whereHas('categories', fn ($c) => $c->where('slug', $request->string('category'))))
            ->orderBy('name')->orderBy('id');

        if (QueryOptimizations::enabled()) {
            $query->with('categories:id,name,slug');
        }

        return ProductResource::collection(
            $query->paginate($request->integer('per_page', config('pedidos.paginacion.productos_por_defecto')))->withQueryString()
        );
    }

    /** GET /api/{tenant}/products/{product} — un id de otra tienda responde 404. */
    public function show(Product $product): ProductResource
    {
        return new ProductResource($product->load('categories:id,name,slug'));
    }
}
