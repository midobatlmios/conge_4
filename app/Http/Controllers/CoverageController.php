<?php

namespace App\Http\Controllers;

use App\Services\Analytics\AbsenceForecast;
use App\Services\Analytics\TeamCoverage;
use App\Support\CurrentCompany;
use App\Support\LeaveRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * « Couverture des équipes » (roadmap 10.3): share of each department away
 * per working day over the next 3 months, and the company's coverage
 * threshold (a leave rule). Admin and RH only.
 */
class CoverageController extends Controller
{
    public function index(TeamCoverage $coverage, AbsenceForecast $forecast): Response
    {
        return Inertia::render('Admin/Coverage', [
            'coverage' => $coverage->heatmap(),
            // Seasonal forecast of sick and planned leave per department (10.5).
            'forecast' => $forecast->compute(),
        ]);
    }

    public function updateThreshold(Request $request, CurrentCompany $current, LeaveRules $rules): RedirectResponse
    {
        $validated = $request->validate(
            ['coverage_threshold' => ['required', 'integer', 'min:5', 'max:100']],
            [],
            ['coverage_threshold' => 'seuil de couverture'],
        );

        $company = $current->get();
        $company->forceFill(['leave_settings' => [...(array) $company->leave_settings, 'coverage_threshold' => (int) $validated['coverage_threshold']]])->save();
        $rules->flush();

        return back()->with('success', 'Seuil de couverture enregistré.');
    }
}
