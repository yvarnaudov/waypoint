<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'phone' => fake()->phoneNumber(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /** Every account starts as a competitor of the default organization, like a sign-up on a single-tenant site. */
    public function configure(): static
    {
        return $this->afterCreating(fn (User $user) => $user->joinOrganization(Organization::default()));
    }

    public function unverified(): static
    {
        return $this->state(fn () => ['email_verified_at' => null]);
    }

    public function organizer(?Organization $organization = null): static
    {
        return $this->inOrganization($organization, Role::Organizer);
    }

    public function administrator(?Organization $organization = null): static
    {
        return $this->inOrganization($organization, Role::Administrator);
    }

    /** Member of this organization only (the default one when null), with this role. */
    public function inOrganization(?Organization $organization, Role $role = Role::Competitor): static
    {
        return $this->afterCreating(function (User $user) use ($organization, $role) {
            $user->organizations()->sync([($organization ?? Organization::default())->getKey() => ['role' => $role]]);
            $user->unsetRelation('organizations');
        });
    }

    /** A fresh sign-up on a multi-tenant site: no organization yet. */
    public function withoutOrganization(): static
    {
        return $this->afterCreating(function (User $user) {
            $user->organizations()->detach();
            $user->unsetRelation('organizations');
        });
    }

    /** A kid account that logs in only by QR card. */
    public function qrOnly(): static
    {
        return $this->state(fn () => ['email' => null, 'email_verified_at' => null, 'password' => Str::random(32)]);
    }
}
