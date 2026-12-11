<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** A signed-in user changing their own name, email and phone. */
class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('phone'))) {
            $this->merge(['phone' => trim($this->input('phone')) ?: null]);
        }

        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower(trim($this->input('email'))) ?: null]);
        }
    }

    /** Whether this request would move the account to a different email address. */
    public function changesEmail(): bool
    {
        return $this->input('email') !== $this->user()->email;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $user = $this->user();

        return [
            'name' => ['required', 'string', 'max:255'],
            // QR-only kids have no email and may stay that way; an account that has one cannot drop it, or it
            // could never use the password reset again.
            'email' => [$user->email === null ? 'nullable' : 'required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:50'],
            // A new address is a new way to take over the account, so it needs the current password.
            'current_password' => [$this->changesEmail() && $user->password_set_at !== null ? 'required' : 'nullable', 'string', 'current_password'],
        ];
    }
}
