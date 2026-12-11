<?php

namespace App\Http\Requests\Administration;

class DisqualifyRunRequest extends OrganizerRequest
{
    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }
}
