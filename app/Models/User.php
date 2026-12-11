<?php

namespace App\Models;

use App\Enums\Role;
use App\Notifications\WelcomeNotification;
use Database\Factories\UserFactory;
use Illuminate\Auth\MustVerifyEmail;
use Illuminate\Contracts\Auth\MustVerifyEmail as MustVerifyEmailContract;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\LaravelPasskeys\Models\Concerns\HasPasskeys;
use Spatie\LaravelPasskeys\Models\Concerns\InteractsWithPasskeys;

#[Fillable(['name', 'email', 'phone', 'role', 'password'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable implements HasPasskeys, MustVerifyEmailContract
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasUuids, InteractsWithPasskeys, MustVerifyEmail, Notifiable, SoftDeletes;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password_set_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'role' => Role::class,
        ];
    }

    /** Accounts without an email (QR-only kids) have nothing to verify. */
    public function hasVerifiedEmail(): bool
    {
        return $this->email === null || $this->email_verified_at !== null;
    }

    /** Whether signing in with a password (or QR card) must be followed by an authenticator code. */
    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at !== null;
    }

    /** Accounts without an email (QR-only kids) still need a name the passkey provider can show. */
    public function getPasskeyName(): string
    {
        return $this->email ?? $this->name;
    }

    public function isAdmin(): bool
    {
        return $this->role === Role::Administrator;
    }

    public function isOrganizer(): bool
    {
        return $this->isAdmin() || $this->role === Role::Organizer;
    }

    /** Emails a link (valid 24h) where the user chooses their own password. */
    public function sendWelcomeNotification(): void
    {
        $this->notify(new WelcomeNotification);
    }

    public function competitions(): BelongsToMany
    {
        return $this->belongsToMany(Competition::class, 'competitors')->withPivot('registered_at');
    }

    public function runs(): HasMany
    {
        return $this->hasMany(Run::class);
    }

    public function loginTokens(): HasMany
    {
        return $this->hasMany(LoginToken::class);
    }
}
