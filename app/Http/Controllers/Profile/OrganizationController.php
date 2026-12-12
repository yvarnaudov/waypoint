<?php

namespace App\Http\Controllers\Profile;

use App\Http\Controllers\Controller;
use App\Http\Requests\SwitchOrganizationRequest;
use App\Models\Organization;
use App\Support\CurrentOrganization;
use Illuminate\Http\RedirectResponse;

/** Chooses the organization a person works in: what the admin pages list and where new races are created. */
class OrganizationController extends Controller
{
    public function switch(SwitchOrganizationRequest $request, Organization $organization, CurrentOrganization $current): RedirectResponse
    {
        $current->switchTo($request->user(), $organization);

        // Admin pages of the previous organization would show its records under the new name, so start from home.
        return redirect()->route('home');
    }
}
