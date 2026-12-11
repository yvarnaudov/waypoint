<?php

namespace App\Http\Controllers\Administration;

use App\Http\Controllers\Controller;
use App\Http\Requests\Administration\SearchUsersRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

class UserSearchController extends Controller
{
    public function __invoke(SearchUsersRequest $request): JsonResponse
    {
        $term = $request->validated('q');

        return response()->json(
            User::query()
                ->where(fn (Builder $q) => $q->where('name', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%"))
                ->orderBy('name')
                ->limit(10)
                ->get(['id', 'name', 'email'])
        );
    }
}
