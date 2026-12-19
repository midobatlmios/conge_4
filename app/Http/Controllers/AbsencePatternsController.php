<?php

namespace App\Http\Controllers;

use App\Models\PersonalDataAccess;
use App\Models\User;
use App\Services\Analytics\AbsencePatterns;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * « Absences répétées » (roadmap 10.2): Bradford factor per employee over the
 * last 52 weeks, and the stops behind one employee's score. Admin and RH only.
 * Both views go to the personal data access log; the stops are loaded on
 * demand (?employee=ID, a partial reload), so each employee opened is logged.
 */
class AbsencePatternsController extends Controller
{
    public function index(Request $request, AbsencePatterns $patterns): Response
    {
        $employee = $request->integer('employee')
            ? User::active()->findOrFail($request->integer('employee'))
            : null;

        return Inertia::render('Admin/AbsencePatterns', [
            'patterns' => function () use ($patterns, $request) {
                $data = $patterns->compute();
                PersonalDataAccess::record($request->user(), null, 'absence_patterns', count($data['rows']).' employé(s) listé(s)');

                return $data;
            },
            'detail' => function () use ($patterns, $request, $employee) {
                if ($employee === null) {
                    return null;
                }
                PersonalDataAccess::record($request->user(), $employee, 'absence_pattern_detail');

                return ['id' => $employee->id, 'name' => $employee->name, 'stops' => $patterns->stopsOf($employee)];
            },
        ]);
    }
}
