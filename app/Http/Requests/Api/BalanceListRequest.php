<?php

namespace App\Http\Requests\Api;

use App\Models\User;

class BalanceListRequest extends ApiListRequest
{
    protected function filters(): array
    {
        return ['employee' => ['bail', 'integer', User::existsInCompany()->whereNull('anonymized_at')]];
    }
}
