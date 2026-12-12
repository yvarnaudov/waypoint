<?php

namespace App\Http\Requests;

use App\Support\CurrentOrganization;
use Illuminate\Foundation\Http\FormRequest;

/** Only multi-tenant sites have organizations to choose between, and only ones the person belongs to. */
class SwitchOrganizationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return CurrentOrganization::isMultiTenant()
            && ($this->user()?->belongsToOrganization($this->route('organization')) ?? false);
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [];
    }
}
