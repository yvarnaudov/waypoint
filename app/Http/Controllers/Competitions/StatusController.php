<?php

namespace App\Http\Controllers\Competitions;

use App\Actions\ChangeCompetitionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Competitions\ChangeStatusRequest;
use App\Models\Competition;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

class StatusController extends Controller
{
    public function update(ChangeStatusRequest $request, Competition $competition, ChangeCompetitionStatus $change): JsonResponse|RedirectResponse
    {
        $change($competition, $request->status());

        return $request->expectsJson() ? response()->json(['status' => $competition->status->value]) : back();
    }
}
