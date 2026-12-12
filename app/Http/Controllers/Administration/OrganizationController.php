<?php

namespace App\Http\Controllers\Administration;

use App\Http\Controllers\Controller;
use App\Http\Requests\Administration\UpdateOrganizationRequest;
use App\Support\CurrentOrganization;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings of the organization being worked in. The slug stays as it is: renaming a club does not change what was
 * created for it.
 */
class OrganizationController extends Controller
{
    public function edit(UpdateOrganizationRequest $request, CurrentOrganization $current): Response
    {
        $organization = $current->get()->loadCount(['members', 'competitions']);

        return Inertia::render('administration/organization/Edit', [
            'organization' => [
                'name' => $organization->name,
                'contact_email' => $organization->contact_email,
                'contact_phone' => $organization->contact_phone,
                'members_count' => $organization->members_count,
                'competitions_count' => $organization->competitions_count,
            ],
        ]);
    }

    public function update(UpdateOrganizationRequest $request, CurrentOrganization $current): RedirectResponse
    {
        $current->get()->update($request->validated());

        return back()->with('message', __('Organization saved.'));
    }
}
