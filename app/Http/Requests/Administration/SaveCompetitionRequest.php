<?php

namespace App\Http\Requests\Administration;

use App\Enums\CompetitionType;
use App\Enums\LocationVisibility;
use App\Enums\StartMode;
use App\Models\Competition;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create (POST) and update (PUT) a competition with its ordered checkpoints. */
class SaveCompetitionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $competition = $this->route('competition');

        return $this->user()?->can('manage', $competition instanceof Competition ? $competition : Competition::class) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $competition = $this->route('competition');

        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2500'],
            'date' => ['required', 'date'],
            'type' => ['required', Rule::enum(CompetitionType::class)],
            'start_mode' => ['required', Rule::enum(StartMode::class)],
            'time_limit_minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
            'location_visibility' => ['required', Rule::enum(LocationVisibility::class)],
            'location_penalty_percent' => ['required', 'integer', 'min:0', 'max:100'],
            'hint_penalty_percent' => ['sometimes', 'integer', 'min:0', 'max:100'],
            // Phone GPS is only good to a few meters at best, so anything tighter than 10 would refuse honest kids.
            'geofence_meters' => ['nullable', 'integer', 'min:10', 'max:1000'],
            'registration_closes_at' => ['nullable', 'date', 'before_or_equal:date'],

            'checkpoints' => ['sometimes', 'array', 'max:100'],
            // An existing checkpoint is referenced by id, and only if it belongs to this competition.
            'checkpoints.*.id' => [
                'nullable', 'uuid', 'distinct',
                Rule::exists('checkpoints', 'id')->where('competition_id', $competition instanceof Competition ? $competition->id : null),
            ],
            'checkpoints.*.name' => ['required', 'string', 'max:255'],
            'checkpoints.*.description' => ['nullable', 'string', 'max:2500'],
            'checkpoints.*.hint' => ['nullable', 'string', 'max:2500'],
            'checkpoints.*.lat' => ['required', 'numeric', 'between:-90,90'],
            'checkpoints.*.lon' => ['required', 'numeric', 'between:-180,180'],
            'checkpoints.*.points' => ['sometimes', 'integer', 'min:0', 'max:1000'],
        ];
    }
}
