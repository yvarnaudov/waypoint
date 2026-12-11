<?php

namespace App\Http\Requests\Auth;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** The `{token}` of a competition's guest join link, and (for someone not signed in) the nickname they chose. */
class GuestJoinRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim(preg_replace('/\s+/u', ' ', $this->input('name')))]);
        }
    }

    /** @return array<string, mixed> */
    public function validationData(): array
    {
        return [...parent::validationData(), 'token' => $this->route('token')];
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'alpha_num:ascii', 'size:48'],
            // Only the form submit carries a nickname. Someone already signed in joins as themselves and needs none.
            'name' => $this->isMethod('post') ? [$this->user() ? 'nullable' : 'required', 'string', 'min:2', 'max:30'] : ['prohibited'],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        // A malformed token is indistinguishable from an unknown one.
        if ($validator->errors()->has('token')) {
            throw new NotFoundHttpException();
        }

        parent::failedValidation($validator);
    }
}
