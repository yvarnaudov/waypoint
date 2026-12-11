<?php

namespace App\Http\Requests\Administration;

use Illuminate\Support\Facades\Gate;

class DeleteUserRequest extends OrganizerRequest
{
    public function authorize(): bool
    {
        return parent::authorize() && Gate::forUser($this->user())->allows('manage', $this->route('user'));
    }
}
