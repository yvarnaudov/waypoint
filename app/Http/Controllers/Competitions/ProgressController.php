<?php

namespace App\Http\Controllers\Competitions;

use App\Actions\BuildProgress;
use App\Http\Controllers\Controller;
use App\Http\Requests\Competitions\ProgressCompetitionRequest;
use App\Models\Competition;
use Illuminate\Http\JsonResponse;

class ProgressController extends Controller
{
    public function __invoke(ProgressCompetitionRequest $request, Competition $competition, BuildProgress $progress): JsonResponse
    {
        return response()->json($progress($request->user(), $competition));
    }
}
