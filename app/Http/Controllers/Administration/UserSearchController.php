<?php

namespace App\Http\Controllers\Administration;

use App\Http\Controllers\Controller;
use App\Http\Requests\Administration\SearchUsersRequest;
use App\Models\User;
use App\Support\CurrentOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

class UserSearchController extends Controller
{
    /** Members of the organization being worked in: the people its organizers can add to a race. */
    public function __invoke(SearchUsersRequest $request, CurrentOrganization $organization): JsonResponse
    {
        $term = $request->validated('q');

        return response()->json(
            User::query()
                ->whereRelation('organizations', 'organizations.id', $organization->get()?->getKey())
                ->where(fn (Builder $q) => $q->where('name', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%"))
                ->orderBy('name')
                ->limit(10)
                ->get(['id', 'name', 'email'])
        );
    }
}
