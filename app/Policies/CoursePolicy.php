<?php

namespace App\Policies;

use App\Policies\Concerns\GrantsResourcePermissions;

class CoursePolicy
{
    use GrantsResourcePermissions;

    protected function permission(): string
    {
        return 'courses';
    }
}
