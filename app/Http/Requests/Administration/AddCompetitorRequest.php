<?php

namespace App\Http\Requests\Administration;

use Illuminate\Database\Query\Builder;
use Illuminate\Validation\Rule;

/** Only members of the competition's organization can be added: an organizer cannot pull in strangers by id. */
class AddCompetitorRequest extends OrganizerRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $organizationId = $this->route('competition')->organization_id;

        return [
            'user_id' => [
                'required',
                'uuid',
                Rule::exists('users', 'id')->whereNull('deleted_at')->where(fn (Builder $q) => $q->whereExists(fn (Builder $q) => $q
                    ->from('organization_user')
                    ->whereColumn('organization_user.user_id', 'users.id')
                    ->where('organization_user.organization_id', $organizationId))),
            ],
        ];
    }
}
