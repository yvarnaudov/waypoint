<?php

namespace App\Http\Controllers;

use App\Actions\BuildDashboard;
use App\Actions\BuildRanking;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    /** Guests get the welcome screen; signed-in users get the dashboard. */
    public function __invoke(Request $request, BuildDashboard $dashboard, BuildRanking $ranking): Response
    {
        $user = $request->user();

        return Inertia::render('Home', $user && $user->hasVerifiedEmail() ? $dashboard($user, $ranking) : []);
    }
}
