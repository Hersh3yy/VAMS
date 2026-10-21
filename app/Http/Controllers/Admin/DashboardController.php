<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Models\Album;
use App\Models\User;
use App\Services\Monitoring\RecentErrors;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController
{
    public function index(RecentErrors $recentErrors): Response
    {
        $stats = [
            'total_users' => User::count(),
            'pending_approvals' => User::where('is_approved', false)->count(),
            'total_albums' => Album::count(),
            'total_admins' => User::where('is_admin', true)->count(),
        ];

        return Inertia::render('Admin/Dashboard', [
            'stats' => $stats,
            'recentErrors' => $recentErrors->summary(),
        ]);
    }
}
