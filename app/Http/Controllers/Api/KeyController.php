<?php

namespace App\Http\Controllers\Api;

use App\Http\Middleware\AuthenticateApiKey;
use App\Models\ApiKey;
use App\Support\CurrentCompany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The key itself: whether it works, for which company, what it reads and until when. */
class KeyController extends ApiController
{
    public function __invoke(Request $request, CurrentCompany $current): JsonResponse
    {
        /** @var ApiKey $key */
        $key = $request->attributes->get(AuthenticateApiKey::KEY);

        return $this->one([
            'company' => $current->get()->name,
            'name' => $key->name,
            'permissions' => $key->permissions,
            'expires_on' => $key->expires_on->toDateString(),
        ]);
    }
}
