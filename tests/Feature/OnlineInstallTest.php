<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

/* T14: app:install belongs to a client's own server; online a company signs itself up. */

uses(RefreshDatabase::class);

test('app:install is refused online', function () {
    $this->artisan('app:install', ['--company' => 'X', '--name' => 'X', '--email' => 'x@x.ma'])->assertFailed();

    expect(User::withoutGlobalScopes()->count())->toBe(0);
});
