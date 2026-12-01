<?php

namespace Tests\Support;

use App\Enums\Role;
use App\Models\Company;
use App\Models\User;

/** A company and one user per kind of access, for isolation tests. */
final class CompanyPeople
{
    public function __construct(
        public readonly Company $company,
        public readonly User $admin,
        public readonly User $hr,
        public readonly User $employee,
    ) {}

    public static function for(Company $company): self
    {
        $user = fn (Role $role) => User::factory()->forCompany($company)->create(['role' => $role]);

        return new self($company, $user(Role::Admin), $user(Role::Hr), $user(Role::User));
    }
}
