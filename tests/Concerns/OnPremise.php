<?php

namespace Tests\Concerns;

use Illuminate\Foundation\Application;

/**
 * Tests of an installation on a client's own server (CompanyHost::onPremise()).
 * As for SingleAddress, the setting must be there before the app starts.
 */
trait OnPremise
{
    public function createApplication(): Application
    {
        $previous = $_SERVER['APP_ON_PREMISE'] ?? null;
        $_SERVER['APP_ON_PREMISE'] = 'true';

        try {
            return parent::createApplication();
        } finally {
            if ($previous === null) {
                unset($_SERVER['APP_ON_PREMISE']);
            } else {
                $_SERVER['APP_ON_PREMISE'] = $previous;
            }
        }
    }
}
