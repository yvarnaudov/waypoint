<?php

namespace App\Http\Controllers\Competitions;

use App\Actions\BuildRanking;
use App\Http\Controllers\Controller;
use App\Http\Requests\Competitions\RankingCompetitionRequest;
use App\Models\Competition;
use Illuminate\Http\JsonResponse;

class RankingController extends Controller
{
    public function __invoke(RankingCompetitionRequest $request, Competition $competition, BuildRanking $ranking): JsonResponse
    {
        return response()->json($ranking($competition, $request->user()));
    }
}
