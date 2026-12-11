<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A revocable QR login credential. Only a SHA-256 hash is stored; the plain token
 * exists once, inside the QR code shown to the organizer.
 */
#[Fillable(['user_id', 'token_hash', 'single_use', 'expires_at', 'used_at', 'revoked_at'])]
class LoginToken extends Model
{
    use HasUuids;

    public const SCREEN_TTL_MINUTES = 5;

    public const PRINTED_TTL_DAYS = 90;

    protected function casts(): array
    {
        return [
            'single_use' => 'boolean',
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array{0: self, 1: string} the stored token and its plain value
     */
    public static function issue(User $user, bool $printed): array
    {
        $plain = Str::random(48);

        $token = $user->loginTokens()->create([
            'token_hash' => self::hash($plain),
            'single_use' => ! $printed,
            'expires_at' => $printed ? now()->addDays(self::PRINTED_TTL_DAYS) : now()->addMinutes(self::SCREEN_TTL_MINUTES),
        ]);

        return [$token, $plain];
    }

    public static function hash(string $plain): string
    {
        return hash('sha256', $plain);
    }

    /** A token that is neither revoked, expired, nor an already-used single-use code, for a live user. */
    public static function findUsable(string $plain): ?self
    {
        return self::query()
            ->where('token_hash', self::hash($plain))
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->where(fn (Builder $q) => $q->where('single_use', false)->orWhereNull('used_at'))
            ->whereHas('user')
            ->with('user')
            ->first();
    }

    /** Marks the token as used. Returns false if a concurrent request consumed a single-use token first. */
    public function consume(): bool
    {
        if (! $this->single_use) {
            $this->forceFill(['used_at' => now()])->save();

            return true;
        }

        return self::query()->whereKey($this->getKey())->whereNull('used_at')->update(['used_at' => now()]) === 1;
    }
}
