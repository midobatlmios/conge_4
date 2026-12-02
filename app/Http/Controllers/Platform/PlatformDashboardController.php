<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Services\PlatformStats;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The platform dashboard (8.31): companies by status, employees, estimated
 * monthly revenue, sign-ups per month, companies "à risque". Counts and
 * amounts only, never a company's personal data.
 */
class PlatformDashboardController extends Controller
{
    public function __invoke(Request $request, PlatformStats $stats): Response
    {
        return Inertia::render('Platform/Dashboard', [
            'stats' => $stats->all(),
            'inactiveAfterDays' => PlatformStats::INACTIVE_AFTER_DAYS,
        ]);
    }
}
