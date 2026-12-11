<?php

namespace App\Http\Controllers\Auth;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class RegisteredUserController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('auth/Register');
    }

    public function store(RegisterRequest $request): RedirectResponse
    {
        // Role is never taken from input: public registration always creates a competitor.
        $user = new User($request->safe()->only(['name', 'email', 'phone', 'password']));
        $user->role = Role::Competitor;
        $user->password_set_at = now();
        $user->save();

        event(new Registered($user));

        Auth::login($user);

        return redirect()->route('home');
    }
}
