<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use Illuminate\View\View;

/** Portada del SaaS: lista las tiendas registradas. */
class HomeController extends Controller
{
    public function __invoke(): View
    {
        $tenants = Tenant::query()
            ->where('active', true)
            ->withCount(['products' => fn ($q) => $q->where('active', true), 'orders'])
            ->orderBy('name')
            ->get();

        return view('home', compact('tenants'));
    }
}
