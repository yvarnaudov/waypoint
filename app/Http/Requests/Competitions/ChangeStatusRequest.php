<?php

namespace App\Http\Requests\Competitions;

use App\Enums\CompetitionStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChangeStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('changeStatus', $this->route('competition')) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::enum(CompetitionStatus::class)],
        ];
    }

    public function status(): CompetitionStatus
    {
        return CompetitionStatus::from($this->validated('status'));
    }
}
