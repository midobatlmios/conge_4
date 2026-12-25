<?php

namespace App\Http\Requests\Api;

use App\Models\Department;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Validation\Validator;

/** Here « limit » counts people, whose absences are never cut between two pages. */
class AbsenceListRequest extends ApiListRequest
{
    /** At once, the first and the last day included: every day of every person is computed. */
    public const MAX_DAYS = 31;

    protected function filters(): array
    {
        return [
            'from' => ['date_format:Y-m-d'],
            'to' => ['date_format:Y-m-d'],
            'employee' => ['bail', 'integer', User::existsInCompany()->whereNull('anonymized_at')],
            'department' => ['bail', 'integer', Department::existsInCompany()],
        ];
    }

    public function after(): array
    {
        return [...parent::after(), function (Validator $validator) {
            if ($validator->errors()->hasAny(['from', 'to'])) {
                return;
            }
            [$from, $to] = $this->period();
            if ($to->lt($from)) {
                $validator->errors()->add('to', 'to ne peut pas être avant from (aujourd’hui, si from n’est pas donné).');
            } elseif ($from->diffInDays($to) >= self::MAX_DAYS) {
                $validator->errors()->add('to', self::MAX_DAYS.' jours au plus à la fois, from et to compris.');
            }
        }];
    }

    /** @return array{0: Carbon, 1: Carbon} The first and the last day; today when not given. */
    public function period(): array
    {
        $from = Carbon::parse($this->query('from') ?? today())->startOfDay();

        return [$from, Carbon::parse($this->query('to') ?? $from)->startOfDay()];
    }
}
