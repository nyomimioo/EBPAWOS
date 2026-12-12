<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\DashboardService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(
        private DashboardService $dashboardService
    ) {}

    public function index(Request $request): View
    {
        return view('dashboard.index', [
            'user' => $request->user(),
            ...$this->dashboardService->getDashboardData(),
        ]);
    }
}
