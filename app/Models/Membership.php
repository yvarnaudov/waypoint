<?php

namespace App\Models;

use App\Enums\Role;
use Illuminate\Database\Eloquent\Relations\Pivot;

/** A person's place in an organization, and their role there. */
class Membership extends Pivot
{
    protected $table = 'organization_user';

    protected function casts(): array
    {
        return [
            'role' => Role::class,
        ];
    }
}
