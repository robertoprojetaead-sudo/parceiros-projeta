<?php

namespace App\Policies;

use App\Policies\Concerns\GrantsResourcePermissions;

class PartnerPolicy
{
    use GrantsResourcePermissions;

    protected function permission(): string
    {
        return 'partners';
    }
}
