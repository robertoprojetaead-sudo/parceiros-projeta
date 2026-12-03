<?php

namespace App\Policies;

use App\Policies\Concerns\GrantsResourcePermissions;

class CertificatePolicy
{
    use GrantsResourcePermissions;

    protected function permission(): string
    {
        return 'certificates';
    }
}
