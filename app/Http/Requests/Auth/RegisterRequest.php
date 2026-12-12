<?php

namespace App\Http\Requests\Auth;

use App\Support\CurrentOrganization;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower(trim($this->input('email')))]);
        }

        if (is_string($this->input('organization_name'))) {
            $this->merge(['organization_name' => Str::squish($this->input('organization_name')) ?: null]);
        }
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:255'],
            'password' => ['required', 'confirmed', Password::defaults()],
            // Multi-tenant sites only: whoever names an organization here creates it and becomes its administrator.
            'organization_name' => CurrentOrganization::isMultiTenant() ? ['nullable', 'string', 'min:2', 'max:100'] : ['prohibited'],
        ];
    }
}
