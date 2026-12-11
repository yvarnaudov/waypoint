<?php

namespace App\Http\Requests\Administration;

use Illuminate\Validation\Rule;

class GuestJoinSettingsRequest extends OrganizerRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'action' => ['required', Rule::in(['enable', 'disable', 'regenerate', 'limit'])],
            'guest_limit' => ['required_if:action,limit', 'integer', 'min:1', 'max:1000'],
        ];
    }
}
