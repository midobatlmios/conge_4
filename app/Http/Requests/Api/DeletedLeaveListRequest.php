<?php

namespace App\Http\Requests\Api;

use Carbon\Carbon;

class DeletedLeaveListRequest extends ApiListRequest
{
    protected function filters(): array
    {
        return ['deleted_since' => [self::moment()]];
    }

    public function deletedSince(): ?Carbon
    {
        return $this->momentOf('deleted_since');
    }
}
