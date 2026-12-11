<?php

namespace App\Http\Requests\Administration;

/** Paginated, searchable admin lists (competitions and users). */
class IndexRequest extends OrganizerRequest
{
    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
