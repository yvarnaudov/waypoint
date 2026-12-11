<?php

namespace App\Models;

use App\Enums\RunEnd;
use Carbon\CarbonInterface;
use Database\Factories\RunFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['competition_id', 'user_id', 'started_at', 'finished_at', 'finish_reason', 'disqualified_at', 'disqualified_reason', 'device_token'])]
class Run extends Model
{
    /** @use HasFactory<RunFactory> */
    use HasFactory, HasUuids;

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'finish_reason' => RunEnd::class,
            'disqualified_at' => 'datetime',
        ];
    }

    public function competition(): BelongsTo
    {
        return $this->belongsTo(Competition::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scans(): HasMany
    {
        return $this->hasMany(Scan::class);
    }

    public function hintReveals(): HasMany
    {
        return $this->hasMany(HintReveal::class);
    }

    public function locationReveals(): HasMany
    {
        return $this->hasMany(LocationReveal::class);
    }

    public function corrections(): HasMany
    {
        return $this->hasMany(RunCorrection::class);
    }

    public function isFinished(): bool
    {
        return $this->finished_at !== null;
    }

    /** Closes the run at `$at`, remembering why. */
    public function close(CarbonInterface $at, RunEnd $reason): void
    {
        $this->update(['finished_at' => $at, 'finish_reason' => $reason]);
    }

    /** Puts the runner back on the course. */
    public function reopen(): void
    {
        $this->update(['finished_at' => null, 'finish_reason' => null]);
    }

    /** The deadline set by the competition's time limit, or null when there is none. */
    public function deadline(): ?CarbonInterface
    {
        $limit = $this->competition->time_limit_minutes;

        return $limit === null ? null : $this->started_at->copy()->addMinutes($limit);
    }

    public function isDisqualified(): bool
    {
        return $this->disqualified_at !== null;
    }
}
