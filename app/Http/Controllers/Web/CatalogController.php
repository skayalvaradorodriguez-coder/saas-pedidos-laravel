<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CatalogController extends Controller
{
    public function index(Request $request): View
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'categoria' => ['nullable', 'string', 'max:80'],
        ]);

        // withCount sobre belongsToMany: cuántos productos activos tiene cada categoría.
        $categories = Category::query()
            ->withCount(['products' => fn ($q) => $q->where('active', true)->where('sku', 'not like', 'MED-%')])
            ->orderBy('name')
            ->get();

        $products = Product::query()->active()
            ->with('categories:id,name,slug')
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.$request->string('q').'%';
                $q->where(fn ($w) => $w->where('name', 'ilike', $term)->orWhere('sku', 'ilike', $term));
            })
            ->when($request->filled('categoria'), fn ($q) => $q->whereHas('categories', fn ($c) => $c->where('slug', $request->string('categoria'))))
            // Los productos técnicos de las mediciones (MED-*) no se muestran en la tienda.
            ->where('sku', 'not like', 'MED-%')
            // Primero el catálogo principal de la tienda; después los productos generados (GEN*).
            ->orderByRaw("case when sku like 'GEN%' then 1 else 0 end")
            ->orderBy('name')->orderBy('id')
            ->paginate(12)
            ->withQueryString();

        return view('catalog.index', [
            'categories' => $categories,
            'products' => $products,
            'selected' => $request->string('categoria')->toString(),
            'search' => $request->string('q')->toString(),
        ]);
    }

    public function show(Product $product): View
    {
        abort_unless($product->active, 404);
        $product->load('categories:id,name,slug');

        // Relacionados: otros productos que comparten alguna categoría.
        $related = Product::query()->active()
            ->whereKeyNot($product->id)
            ->whereHas('categories', fn ($q) => $q->whereIn('categories.id', $product->categories->modelKeys()))
            ->orderBy('name')
            ->limit(4)
            ->get();

        return view('catalog.show', compact('product', 'related'));
    }
}
