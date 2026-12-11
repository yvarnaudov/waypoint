<?php

namespace App\Http\Requests\Administration;

use Illuminate\Foundation\Http\FormRequest;

/** Base for administration endpoints without input of their own: organizers only. */
abstract class OrganizerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isOrganizer() ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }
}
