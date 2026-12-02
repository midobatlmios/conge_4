<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Services\PlatformStats;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Aide" of the platform administration (8.39). The prices and delays come
 * from config/billing.php so the page never disagrees with what runs.
 */
class PlatformHelpController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('Platform/Help', [
            'billing' => [
                'monthly_price' => (int) config('billing.monthly_price'),
                'yearly_price' => (int) config('billing.yearly_price'),
                'payment_days' => (int) config('billing.payment_days'),
                'read_only_after_days' => (int) config('billing.read_only_after_days'),
                'closure_days' => (int) config('billing.closure_days'),
            ],
            'inactiveAfterDays' => PlatformStats::INACTIVE_AFTER_DAYS,
        ]);
    }
}
