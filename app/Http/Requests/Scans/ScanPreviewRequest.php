<?php

namespace App\Http\Requests\Scans;

use Illuminate\Foundation\Http\FormRequest;

/** Validates the `{token}` URL segment used to preview a scanned checkpoint before confirming. */
class ScanPreviewRequest extends FormRequest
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
}
