<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        return view('pages.inventory.dashboard', [
            'pendingSoCount' => 3,
            'pendingPrCount' => 2,
            'activeTransferCount' => 4,
            'activeWoCount' => 6,
            'unreadNotificationsCount' => 5,
            'headerNotifications' => [],
            'kpis' => [
                'so_active' => 12,
                'pr_open' => 4,
                'wh_transit' => 6,
                'wo_wip' => 9,
                'fg_ready' => 5,
            ],
            'warehouses' => [],
            'recentOrders' => [],
        ]);
    }
}