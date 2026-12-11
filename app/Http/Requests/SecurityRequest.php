<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** For the security page endpoints that take no input of their own: only a signed-in user may call them. */
class SecurityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [];
    }
}
