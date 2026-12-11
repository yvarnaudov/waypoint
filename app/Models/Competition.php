<?php

namespace App\Models;

use App\Enums\CompetitionStatus;
use App\Enums\CompetitionType;
use App\Enums\LocationVisibility;
use App\Enums\StartMode;
use Database\Factories\CompetitionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'name', 'description', 'date', 'status', 'type', 'start_mode', 'time_limit_minutes',
    'location_visibility', 'location_penalty_percent', 'hint_penalty_percent', 'geofence_meters', 'guest_token', 'guest_limit', 'registration_closes_at', 'started_at',
])]
class Competition extends Model
{
    /** @use HasFactory<CompetitionFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    protected function casts(): array
    {
        return [
            'date' => 'datetime',
            'registration_closes_at' => 'datetime',
            'started_at' => 'datetime',
            'status' => CompetitionStatus::class,
            'type' => CompetitionType::class,
            'start_mode' => StartMode::class,
            'location_visibility' => LocationVisibility::class,
        ];
    }

    public function checkpoints(): HasMany
    {
        return $this->hasMany(Checkpoint::class)->orderBy('order');
    }

    public function competitors(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'competitors')->withPivot('registered_at');
    }

    public function runs(): HasMany
    {
        return $this->hasMany(Run::class);
    }

    public function isStarted(): bool
    {
        return $this->status === CompetitionStatus::Started;
    }

    /** Points lost for showing this checkpoint's location: its share of the checkpoint's own points. */
    public function locationPenaltyFor(Checkpoint $checkpoint): int
    {
        return (int) round($checkpoint->points * $this->location_penalty_percent / 100);
    }

    /** Points lost for showing this checkpoint's extra hint: its share of the checkpoint's own points. */
    public function hintPenaltyFor(Checkpoint $checkpoint): int
    {
        return (int) round($checkpoint->points * $this->hint_penalty_percent / 100);
    }

    /** What a scan of this checkpoint earns after what the runner paid to see. Never below zero. */
    public function pointsFor(Checkpoint $checkpoint, bool $locationRevealed, bool $hintRevealed): int
    {
        $penalty = ($locationRevealed ? $this->locationPenaltyFor($checkpoint) : 0) + ($hintRevealed ? $this->hintPenaltyFor($checkpoint) : 0);

        return max(0, $checkpoint->points - $penalty);
    }
}
