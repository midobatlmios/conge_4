<?php

namespace App\Services;

use App\Models\CompanySetting;
use App\Models\Department;
use App\Models\User;
use App\Support\CurrentCompany;

/**
 * The welcome checklist on a new company's dashboard (8.26): the first things
 * to set up, each ticked from the data itself (nothing to tick by hand). Shown
 * to Admin and RH until every step is done or someone dismisses it.
 */
class SetupChecklist
{
    /**
     * @return list<array{key: string, done: bool, href: string}>|null null: nothing to show.
     */
    public function for(User $user): ?array
    {
        $company = app(CurrentCompany::class)->get();
        if (! $user->isHr() || $company->setup_dismissed_at !== null) {
            return null;
        }

        $steps = $this->steps();

        return collect($steps)->every('done') ? null : $steps;
    }

    /** @return list<array{key: string, done: bool, href: string}> */
    public function steps(): array
    {
        $settings = CompanySetting::current();

        return [
            ['key' => 'brand', 'done' => $settings->logo_path !== null || $settings->brand_color !== null, 'href' => route('admin.company.edit')],
            ['key' => 'departments', 'done' => Department::query()->exists(), 'href' => route('admin.departments.index')],
            // The hours have defaults; the day clock-ins start is empty until HR saves the schedule.
            ['key' => 'schedule', 'done' => $settings->attendance_started_on !== null, 'href' => route('admin.attendance.index')],
            // More than the person who signed the company up.
            ['key' => 'employees', 'done' => User::query()->count() > 1, 'href' => route('admin.import.index')],
            ['key' => 'invitations', 'done' => User::query()->whereNotNull('invited_at')->exists(), 'href' => route('admin.users.index')],
        ];
    }
}
