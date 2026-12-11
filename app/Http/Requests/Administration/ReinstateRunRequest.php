<?php

namespace App\Http\Requests\Administration;

/** An organizer correction. The reason is mandatory: it goes into the audit trail. */
class ReinstateRunRequest extends OrganizerRequest
{
    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'note' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }
}
