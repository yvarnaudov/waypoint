<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Session\Session;

/**
 * The organization the signed-in person is working in: what the admin pages list and where new things are created.
 *
 * It never grants access by itself: rights on a competition are checked against that competition's own organization.
 * Single-tenant sites always answer the default organization; multi-tenant sites answer the one chosen in the session
 * if the person belongs to it, otherwise their first, or null when they belong to none yet.
 */
class CurrentOrganization
{
    public const SESSION_KEY = 'organization_id';

    /** @var array<string, ?Organization> Resolved per user, so tests that switch users in one process stay correct. */
    private array $resolved = [];

    public function __construct(private AuthFactory $auth, private Session $session) {}

    public function get(): ?Organization
    {
        $user = $this->auth->guard()->user();
        $key = $user?->getKey() ?? '';

        if (! array_key_exists($key, $this->resolved)) {
            $this->resolved[$key] = $this->resolve($user);
        }

        return $this->resolved[$key];
    }

    public function switchTo(User $user, Organization $organization): void
    {
        $this->session->put(self::SESSION_KEY, $organization->getKey());
        $this->resolved[$user->getKey()] = $organization;
    }

    /** Whether this person is the only administrator of the organization: it must never be left without one. */
    public function isLastAdministrator(User $user): bool
    {
        $organization = $this->get();

        return $organization !== null
            && $user->isAdminOf($organization)
            && $organization->members()->wherePivot('role', Role::Administrator)->count() === 1;
    }

    public static function isMultiTenant(): bool
    {
        return (bool) config('tenancy.multi');
    }

    /** Whether pages should say which organization a race belongs to: only for people who see races of several. */
    public static function namesOrganizationsFor(?User $user): bool
    {
        return self::isMultiTenant() && $user !== null && $user->organizations->count() > 1;
    }

    private function resolve(?User $user): ?Organization
    {
        if (! self::isMultiTenant()) {
            return Organization::default();
        }

        if ($user === null) {
            return null;
        }

        $chosen = $this->session->get(self::SESSION_KEY);

        return $user->organizations->firstWhere('id', $chosen) ?? $user->organizations->sortBy('name')->first();
    }
}
