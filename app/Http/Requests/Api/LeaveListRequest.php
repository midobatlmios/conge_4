<?php

namespace App\Http\Requests\Api;

use App\Enums\LeaveStatus;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

class LeaveListRequest extends ApiListRequest
{
    protected function filters(): array
    {
        return [
            'employee' => ['bail', 'integer', User::existsInCompany()->whereNull('anonymized_at')],
            'status' => [Rule::in(array_map(fn (LeaveStatus $status) => $status->code(), LeaveStatus::cases()))],
            'from' => ['date_format:Y-m-d'],
            'to' => ['date_format:Y-m-d', 'after_or_equal:from'],
            'updated_since' => [self::moment()],
        ];
    }

    public function status(): ?LeaveStatus
    {
        return Arr::first(LeaveStatus::cases(), fn (LeaveStatus $status) => $status->code() === $this->validated('status'));
    }

    public function updatedSince(): ?Carbon
    {
        return $this->momentOf('updated_since');
    }
}
