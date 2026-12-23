<?php

namespace App\Http\Controllers;

use App\Models\PersonalDataAccess;
use App\Models\User;
use App\Support\CurrentCompany;
use App\Support\SecurityPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The company's sign-in rules (Administrateur only): passwords, lock, two-step sign-in. */
class SecurityPolicyController extends Controller
{
    public function edit(): Response
    {
        $users = User::active()->orderBy('name')->get(['id', 'name', 'role', 'two_factor_confirmed_at']);
        [$with, $without] = $users->partition(fn (User $user) => $user->hasTwoFactor());

        return Inertia::render('Admin/Security', [
            'policy' => SecurityPolicy::for()->all(),
            'twoFactor' => [
                'enabled' => $with->count(),
                'total' => $users->count(),
                // The accounts that see everyone's data: who still signs in with a password only.
                'hrWithout' => $without->filter(fn (User $user) => $user->canViewHr())->pluck('name')->values(),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'password_min_length' => ['required', 'integer', 'between:8,64'],
            'password_mixed' => ['required', 'boolean'],
            'password_expiry_days' => ['nullable', 'integer', 'between:30,730'],
            'max_attempts' => ['required', 'integer', 'between:3,10'],
            'lockout_minutes' => ['required', 'integer', 'between:1,1440'],
            'two_factor' => ['required', Rule::in([SecurityPolicy::NOBODY, SecurityPolicy::HR, SecurityPolicy::EVERYONE])],
        ], [], [
            'password_min_length' => 'longueur minimale',
            'password_expiry_days' => 'durée de validité',
            'max_attempts' => 'nombre d’essais',
            'lockout_minutes' => 'durée du blocage',
        ]);

        $values = [
            'password_min_length' => (int) $data['password_min_length'],
            'password_mixed' => (bool) $data['password_mixed'],
            'password_expiry_days' => isset($data['password_expiry_days']) ? (int) $data['password_expiry_days'] : null,
            'max_attempts' => (int) $data['max_attempts'],
            'lockout_minutes' => (int) $data['lockout_minutes'],
            'two_factor' => $data['two_factor'],
        ];

        app(CurrentCompany::class)->get()->forceFill(['security_settings' => $values])->save();
        PersonalDataAccess::record($request->user(), null, 'security_policy');

        return back()->with('success', 'Règles de connexion enregistrées.');
    }
}
