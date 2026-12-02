<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * An administrator of the platform itself (8.28), not of a company: signs in
 * on admin.{domain} with the "platform" guard and never on a company's space.
 * Not company-owned, so no BelongsToCompany.
 */
class PlatformAdmin extends Authenticatable
{
    protected $fillable = ['name', 'email', 'password'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'last_login_at' => 'datetime',
        ];
    }
}
