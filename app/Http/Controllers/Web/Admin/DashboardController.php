<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Services\TenantDashboard;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(TenantDashboard $dashboard): View
    {
        return view('admin.dashboard', $dashboard->build());
    }
}
