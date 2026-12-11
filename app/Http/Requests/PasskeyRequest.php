<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Adds a passkey (the browser's signed response to the options we issued) or renames one. */
class PasskeyRequest extends FormRequest
{
    public const MAX_PER_USER = 10;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        if ($this->isMethod('POST')) {
            return [
                'name' => ['nullable', 'string', 'max:60'],
                'credential' => ['required', 'array'],
            ];
        }

        return [
            'name' => ['required', 'string', 'max:60'],
        ];
    }
}
