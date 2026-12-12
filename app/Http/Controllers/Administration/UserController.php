<?php

namespace App\Http\Controllers\Administration;

use App\Enums\Role;
use App\Enums\ScanFailure;
use App\Exceptions\ScanRejected;
use App\Http\Controllers\Controller;
use App\Http\Requests\Administration\CreateUserRequest;
use App\Http\Requests\Administration\DeleteUserRequest;
use App\Http\Requests\Administration\IndexRequest;
use App\Http\Requests\Administration\RemoveMembershipRequest;
use App\Http\Requests\Administration\SaveUserRequest;
use App\Models\User;
use App\Support\CurrentOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    /** Members of the organization being worked in, with their role there. */
    public function index(IndexRequest $request, CurrentOrganization $current): Response
    {
        $actor = $request->user();
        $organization = $current->get();

        $users = User::query()
            ->whereRelation('organizations', 'organizations.id', $organization->getKey())
            ->with('organizations')
            ->when($request->validated('search'), fn (Builder $q, string $term) => $q->where(
                fn (Builder $q) => $q->where('name', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%")->orWhere('phone', 'like', "%{$term}%")
            ))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'role' => $user->roleIn($organization)->value,
                // The whole account (edit details, login QR, delete) versus only their place in this organization.
                'can_manage' => Gate::forUser($actor)->allows('manage', $user),
                'can_manage_membership' => Gate::forUser($actor)->allows('manageMembership', $user),
                'in_other_organizations' => $user->organizations->count() > 1,
            ]);

        return Inertia::render('administration/users/Index', [
            'search' => $request->validated('search', ''),
            'users' => $users,
            'roles' => $this->assignableRoles($actor),
        ]);
    }

    public function create(CreateUserRequest $request): Response
    {
        return Inertia::render('administration/users/Edit', [
            'user' => null,
            'roles' => $this->assignableRoles($request->user()),
        ]);
    }

    public function store(SaveUserRequest $request, CurrentOrganization $current): RedirectResponse
    {
        $user = new User($request->safe()->except('role'));
        // The person never learns this password: they get a welcome link to choose theirs, or a QR login card.
        $user->password = Str::random(40);
        $user->save();
        $user->joinOrganization($current->get(), Role::tryFrom($request->validated('role', '')) ?? Role::Competitor);

        if ($user->email !== null) {
            $user->sendWelcomeNotification();
        }

        return redirect()
            ->route('administration.users.index')
            ->with('message', $user->email !== null
                ? __('User created. A welcome email with a link to set their password was sent.')
                : __('User created. Without an email they sign in with a QR login card.'));
    }

    public function edit(CreateUserRequest $request, User $user): Response
    {
        abort_unless(Gate::forUser($request->user())->allows('manageMembership', $user), 403);

        return Inertia::render('administration/users/Edit', [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'role' => $user->role?->value,
                // False for someone who also belongs elsewhere: only their role here can change.
                'account_editable' => Gate::forUser($request->user())->allows('manage', $user),
            ],
            'roles' => $this->assignableRoles($request->user()),
        ]);
    }

    public function update(SaveUserRequest $request, User $user, CurrentOrganization $current): RedirectResponse
    {
        $emailChanged = $request->has('email') && $request->validated('email') !== $user->email;

        $user->fill($request->safe()->except('role'));

        // The role is the one in the organization being worked in; other organizations keep theirs.
        if ($request->has('role') && $user->belongsToOrganization($current->get())) {
            $user->organizations()->updateExistingPivot($current->get()->getKey(), ['role' => $request->validated('role')]);
        }

        if ($emailChanged) {
            $user->email_verified_at = null;
        }

        $user->save();

        if ($emailChanged && $user->email !== null) {
            $user->sendEmailVerificationNotification();
        }

        return redirect()->route('administration.users.index')->with('message', __('User saved.'));
    }

    public function destroy(DeleteUserRequest $request, User $user): RedirectResponse
    {
        if ($user->is($request->user())) {
            throw new ScanRejected(ScanFailure::CannotDeleteSelf);
        }

        $user->delete();

        return back()->with('message', __('User deleted.'));
    }

    /**
     * Takes the person out of the organization being worked in. Their account, other organizations and past runs stay.
     */
    public function removeMembership(RemoveMembershipRequest $request, User $user, CurrentOrganization $current): RedirectResponse
    {
        if ($user->is($request->user())) {
            throw new ScanRejected(ScanFailure::CannotRemoveSelf);
        }

        if ($current->isLastAdministrator($user)) {
            throw new ScanRejected(ScanFailure::LastAdministrator);
        }

        $user->organizations()->detach($current->get()->getKey());

        return back()->with('message', __(':name was removed from the organization.', ['name' => $user->name]));
    }

    /** @return list<string> */
    private function assignableRoles(User $actor): array
    {
        return collect(Role::cases())
            ->filter(fn (Role $role) => Gate::forUser($actor)->allows('assign-role', $role))
            ->map(fn (Role $role) => $role->value)
            ->values()
            ->all();
    }
}
