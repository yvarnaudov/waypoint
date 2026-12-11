<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['run_id', 'checkpoint_id', 'revealed_at'])]
class LocationReveal extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected function casts(): array
    {
        return ['revealed_at' => 'datetime'];
    }
}
