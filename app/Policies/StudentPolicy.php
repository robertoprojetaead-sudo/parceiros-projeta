<?php

namespace App\Policies;

use App\Policies\Concerns\GrantsResourcePermissions;

class StudentPolicy
{
    use GrantsResourcePermissions;

    protected function permission(): string
    {
        return 'students';
    }
}
