<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['run_id', 'checkpoint_id', 'scanned_at', 'points_awarded', 'location_revealed', 'hint_revealed', 'manual', 'client_id', 'offline', 'received_at', 'distance_m'])]
class Scan extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return [
            'scanned_at' => 'datetime',
            'location_revealed' => 'boolean',
            'hint_revealed' => 'boolean',
            'manual' => 'boolean',
            'offline' => 'boolean',
            'received_at' => 'datetime',
        ];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(Run::class);
    }

    public function checkpoint(): BelongsTo
    {
        return $this->belongsTo(Checkpoint::class);
    }
}
