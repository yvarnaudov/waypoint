<?php

namespace App\Http\Requests\Administration;

use Illuminate\Support\Facades\Gate;

/** Removing someone from the organization being worked in: the same rights as changing their role there. */
class RemoveMembershipRequest extends OrganizerRequest
{
    public function authorize(): bool
    {
        return parent::authorize() && Gate::forUser($this->user())->allows('manageMembership', $this->route('user'));
    }
}
