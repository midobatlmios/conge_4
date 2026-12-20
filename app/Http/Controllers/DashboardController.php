<?php

namespace App\Http\Controllers;

use App\Services\AttendanceCalculator;
use App\Services\LeaveCalculator;
use App\Services\SetupChecklist;
use App\Support\CurrentCompany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request, LeaveCalculator $calculator): Response
    {
        $user = $request->user();

        return Inertia::render('Dashboard', [
            'auth' => [
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role,
                    'is_manager' => $user->approvesRequests(),
                    'can' => $user->permissions(),
                    'remaining_days' => $calculator->remainingDays($user->id, now()->year),
                ],
            ],
            'demandes' => $user->demandes()->with('documents')->latest()->get(),
            // The clock-in / clock-out card.
            'attendance' => AttendanceController::todayState($user, app(AttendanceCalculator::class)),
            // A new company's first steps (Admin and RH), until done or dismissed.
            'setup' => app(SetupChecklist::class)->for($user),
            // Arrival / departure tasks assigned to them (7.1a): as manager, employee or named person.
            'checklistTasks' => \App\Models\ChecklistTask::assignedTo($user)->get()->map(fn ($task) => $task->present($user))->all(),
        ]);
    }

    /** Hides the welcome checklist for the whole company. */
    public function dismissSetup(): RedirectResponse
    {
        app(CurrentCompany::class)->get()->update(['setup_dismissed_at' => now()]);

        return back();
    }
}
