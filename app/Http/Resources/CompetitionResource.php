<?php

namespace App\Http\Resources;

use App\Models\Competition;
use App\Support\CurrentOrganization;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Competition */
class CompetitionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'date' => $this->date->toIso8601String(),
            'status' => $this->status->value,
            'type' => $this->type->value,
            'start_mode' => $this->start_mode->value,
            'time_limit_minutes' => $this->time_limit_minutes,
            'location_visibility' => $this->location_visibility->value,
            'location_penalty_percent' => $this->location_penalty_percent,
            'hint_penalty_percent' => $this->hint_penalty_percent,
            'geofence_meters' => $this->geofence_meters,
            'registration_closes_at' => $this->registration_closes_at?->toIso8601String(),
            'started_at' => $this->started_at?->toIso8601String(),
            'checkpoints_count' => $this->whenCounted('checkpoints'),
            'competitors_count' => $this->whenCounted('competitors'),
            'registered' => $this->whenHas('registered', fn () => (bool) $this->registered),
            'organization' => $this->when(CurrentOrganization::namesOrganizationsFor($request->user()), fn () => $this->organization->name),
        ];
    }
}
