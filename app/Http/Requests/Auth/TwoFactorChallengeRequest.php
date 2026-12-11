<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class TwoFactorChallengeRequest extends FormRequest
{
    private const MAX_ATTEMPTS = 5;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'code' => ['nullable', 'string', 'required_without:recovery_code'],
            'recovery_code' => ['nullable', 'string', 'required_without:code'],
        ];
    }

    /**
     * A six-digit code has a million possibilities, so guessing has to be capped per account, not per address: the
     * attacker already holds the password and can come from anywhere.
     *
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(User $user): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey($user), self::MAX_ATTEMPTS)) {
            return;
        }

        event(new Lockout($this));

        throw ValidationException::withMessages([
            $this->filled('code') ? 'code' : 'recovery_code' => __('Too many attempts. Try again in :seconds seconds.', [
                'seconds' => RateLimiter::availableIn($this->throttleKey($user)),
            ]),
        ]);
    }

    public function recordFailure(User $user): void
    {
        RateLimiter::hit($this->throttleKey($user));
    }

    public function clearFailures(User $user): void
    {
        RateLimiter::clear($this->throttleKey($user));
    }

    private function throttleKey(User $user): string
    {
        return 'two-factor:'.$user->getKey();
    }
}
