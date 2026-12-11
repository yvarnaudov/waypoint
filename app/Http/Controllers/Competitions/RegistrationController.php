<?php

namespace App\Http\Controllers\Competitions;

use App\Actions\RegisterForCompetition;
use App\Http\Controllers\Controller;
use App\Http\Requests\Competitions\RegisterCompetitionRequest;
use App\Models\Competition;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

class RegistrationController extends Controller
{
    public function store(RegisterCompetitionRequest $request, Competition $competition, RegisterForCompetition $register): JsonResponse|RedirectResponse
    {
        $register($request->user(), $competition);

        return $request->expectsJson() ? response()->json(['registered' => true]) : back();
    }
}
