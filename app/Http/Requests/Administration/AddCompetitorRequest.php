<?php

namespace App\Http\Requests\Administration;

use Illuminate\Validation\Rule;

class AddCompetitorRequest extends OrganizerRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'user_id' => ['required', 'uuid', Rule::exists('users', 'id')->whereNull('deleted_at')],
        ];
    }
}
