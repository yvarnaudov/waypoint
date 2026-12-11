<?php

namespace App\Http\Requests\Auth;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Validates the `{token}` route segment of the QR login URLs. */
class QrLoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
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
        ];
    }

    /** A malformed token is indistinguishable from an unknown one. */
    protected function failedValidation(Validator $validator): void
    {
        throw new NotFoundHttpException();
    }
}
