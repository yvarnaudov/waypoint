<?php

namespace App\Http\Requests\Scans;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The payload of a checkpoint QR code. Which device sent it comes from the `device` cookie. A scan queued offline
 * also carries the time it was made (`scanned_at`) and a `client_id` so it can be uploaded safely, and more than once.
 */
class ScanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'alpha_num:ascii', 'size:40', 'exists:checkpoints,qr_token'],
            // Only for scans queued while offline: when the phone scanned, and an id that makes re-sending harmless.
            'scanned_at' => ['nullable', 'date'],
            'client_id' => ['nullable', 'uuid'],
            // Where the phone is. Only used when the competition has a geofence, and only to judge this scan.
            'lat' => ['nullable', 'required_with:lon', 'numeric', 'between:-90,90'],
            'lon' => ['nullable', 'required_with:lat', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0', 'max:100000'],
        ];
    }
}
