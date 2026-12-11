<?php

namespace App\Http\Requests\Administration;

/** Typeahead for picking runners. */
class SearchUsersRequest extends OrganizerRequest
{
    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'q' => ['required', 'string', 'min:2', 'max:100'],
        ];
    }
}
