<?php

namespace App\Http\Controllers;

use App\Services\Analytics\PayAnalytics;
use App\Services\Analytics\RecruitmentFunnel;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * « Recrutement et rémunération » (roadmap 10.6): recruitment funnel per
 * offer, payroll cost per department year on year, and pay spread per job
 * title (groups under 5 hidden). Admin and RH only; figures only, nobody's
 * own salary.
 */
class RecruitmentPayController extends Controller
{
    public function index(Request $request, RecruitmentFunnel $funnel, PayAnalytics $pay): Response
    {
        $year = (int) $request->integer('year', now()->year);
        $year = max(now()->year - 10, min(now()->year, $year));

        return Inertia::render('Admin/RecruitmentPay', [
            'funnel' => $funnel->compute(),
            'payroll' => $pay->payroll($year),
            'spread' => $pay->spread(),
            'years' => range(now()->year, now()->year - 4),
        ]);
    }
}
