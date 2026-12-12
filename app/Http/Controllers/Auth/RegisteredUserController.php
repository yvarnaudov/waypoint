<?php

namespace App\Http\Controllers\Auth;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\Organization;
use App\Models\User;
use App\Support\CurrentOrganization;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class RegisteredUserController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('auth/Register', [
            'canCreateOrganization' => CurrentOrganization::isMultiTenant(),
        ]);
    }

    public function store(RegisterRequest $request): RedirectResponse
    {
        // Role is never taken from input. Single-tenant sites make every sign-up a competitor of the one organization.
        // Multi-tenant ones either create the organization the person named, with them as its administrator, or leave
        // the account outside any organization until a join link or an organizer brings it in.
        $user = DB::transaction(function () use ($request) {
            $user = new User($request->safe()->only(['name', 'email', 'phone', 'password']));
            $user->password_set_at = now();
            $user->save();

            if (! CurrentOrganization::isMultiTenant()) {
                $user->joinOrganization(Organization::default(), Role::Competitor);
            } elseif ($request->validated('organization_name') !== null) {
                $user->joinOrganization(Organization::createNamed($request->validated('organization_name')), Role::Administrator);
            }

            return $user;
        });

        event(new Registered($user));

        Auth::login($user);

        return redirect()->route('home');
    }
}
