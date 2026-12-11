<?php

namespace App\Http\Controllers\Competitions;

use App\Actions\StartRun;
use App\Http\Controllers\Controller;
use App\Http\Requests\Competitions\StartCompetitionRequest;
use App\Models\Competition;
use App\Support\DeviceCookie;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

class RunController extends Controller
{
    public function store(StartCompetitionRequest $request, Competition $competition, StartRun $startRun): JsonResponse|RedirectResponse
    {
        $run = $startRun($request->user(), $competition, $request->cookie('device'));

        // The cookie binds this run to this phone; scans from any other device are refused (until an organizer resets it).
        $response = $request->expectsJson()
            ? response()->json(['started_at' => $run->started_at->toIso8601String()], 201)
            : back();

        return $response->withCookie(DeviceCookie::make($run->device_token));
    }
}
