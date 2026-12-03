<?php

namespace App\Policies;

use App\Policies\Concerns\GrantsResourcePermissions;

class SchoolClassPolicy
{
    use GrantsResourcePermissions;

    protected function permission(): string
    {
        return 'classes';
    }
}
