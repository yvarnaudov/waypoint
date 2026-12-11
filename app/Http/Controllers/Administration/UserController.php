<?php

namespace App\Http\Controllers\Administration;

use App\Enums\Role;
use App\Enums\ScanFailure;
use App\Exceptions\ScanRejected;
use App\Http\Controllers\Controller;
use App\Http\Requests\Administration\CreateUserRequest;
use App\Http\Requests\Administration\DeleteUserRequest;
use App\Http\Requests\Administration\IndexRequest;
use App\Http\Requests\Administration\SaveUserRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(IndexRequest $request): Response
    {
        $actor = $request->user();

        $users = User::query()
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
                'role' => $user->role->value,
                'can_manage' => Gate::forUser($actor)->allows('manage', $user),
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

    public function store(SaveUserRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $user = new User(['role' => Role::Competitor, ...$data]);
        // The person never learns this password: they get a welcome link to choose theirs, or a QR login card.
        $user->password = Str::random(40);
        $user->save();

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
        abort_unless(Gate::forUser($request->user())->allows('manage', $user), 403);

        return Inertia::render('administration/users/Edit', [
            'user' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'phone' => $user->phone, 'role' => $user->role->value],
            'roles' => $this->assignableRoles($request->user()),
        ]);
    }

    public function update(SaveUserRequest $request, User $user): RedirectResponse
    {
        $emailChanged = $request->has('email') && $request->validated('email') !== $user->email;

        $user->fill($request->validated());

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
