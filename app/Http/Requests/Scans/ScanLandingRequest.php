<?php

namespace App\Http\Requests\Scans;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** The URL encoded in a printed checkpoint QR. An unknown or malformed token is simply a 404. */
class ScanLandingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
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
            'token' => ['required', 'string', 'alpha_num:ascii', 'size:40', 'exists:checkpoints,qr_token'],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new NotFoundHttpException();
    }
}
