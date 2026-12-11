<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/** Welcome flow: a user chooses their first password. Only allowed until they have done so. */
class SetPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->route('user')->password_set_at === null;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'password' => ['required', 'confirmed', Password::defaults()],
        ];
    }
}
