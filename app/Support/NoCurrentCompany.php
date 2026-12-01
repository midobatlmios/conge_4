<?php

namespace App\Support;

use RuntimeException;

/**
 * A company-owned model was read or created with no current company: a
 * command or job forgot CurrentCompany::set()/run(). Failing loudly beats
 * mixing two companies' data.
 */
class NoCurrentCompany extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('No current company: call CurrentCompany::set() or run() before using company-owned data.');
    }
}
