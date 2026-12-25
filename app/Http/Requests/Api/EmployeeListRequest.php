<?php

namespace App\Http\Requests\Api;

use Carbon\Carbon;
use Illuminate\Validation\Rule;

class EmployeeListRequest extends ApiListRequest
{
    protected function filters(): array
    {
        return [
            'status' => [Rule::in(['active', 'left', 'all'])],
            'matricule' => ['string', 'max:50'],
            'updated_since' => [self::moment()],
        ];
    }

    public function updatedSince(): ?Carbon
    {
        return $this->momentOf('updated_since');
    }
}
