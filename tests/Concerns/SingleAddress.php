<?php

namespace Tests\Concerns;

use Illuminate\Foundation\Application;

/**
 * Tests of the "one address for every company" mode (CompanyHost::single()).
 * The setting must be there before the app starts: the platform's routes
 * depend on it. To run any other test in this mode, isolation tests first:
 *
 *   APP_SINGLE_ADDRESS=true php artisan test --filter=Isolation
 */
trait SingleAddress
{
    public function createApplication(): Application
    {
        $previous = $_SERVER['APP_SINGLE_ADDRESS'] ?? null;
        $_SERVER['APP_SINGLE_ADDRESS'] = 'true';

        try {
            return parent::createApplication();
        } finally {
            if ($previous === null) {
                unset($_SERVER['APP_SINGLE_ADDRESS']);
            } else {
                $_SERVER['APP_SINGLE_ADDRESS'] = $previous;
            }
        }
    }
}
