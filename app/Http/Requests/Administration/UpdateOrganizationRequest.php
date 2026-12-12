<?php

namespace App\Http\Requests\Administration;

use App\Support\CurrentOrganization;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/**
 * The organization's own settings: only its administrators, and only on multi-tenant sites (a single-tenant site never
 * shows the organization's name, so there is nothing to set).
 */
class UpdateOrganizationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return CurrentOrganization::isMultiTenant() && ($this->user()?->isAdmin() ?? false);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => Str::squish($this->input('name'))]);
        }

        if (is_string($this->input('contact_email'))) {
            $this->merge(['contact_email' => Str::lower(trim($this->input('contact_email'))) ?: null]);
        }

        if (is_string($this->input('contact_phone'))) {
            $this->merge(['contact_phone' => trim($this->input('contact_phone')) ?: null]);
        }
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        // Same limits as naming an organization at sign-up.
        return $this->isMethod('GET') ? [] : [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'contact_email' => ['nullable', 'string', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:50'],
        ];
    }
}
