<?php

namespace App\Http\Requests\Administration;

use App\Enums\CompetitionStatus;
use Illuminate\Validation\Rule;

/** The admin list of competitions: the shared search and paging, plus a filter by status. */
class IndexCompetitionsRequest extends IndexRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'status' => ['sometimes', 'nullable', Rule::enum(CompetitionStatus::class)],
        ];
    }
}
