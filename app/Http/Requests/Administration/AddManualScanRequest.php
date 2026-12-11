<?php

namespace App\Http\Requests\Administration;

use App\Models\Run;
use Illuminate\Validation\Rule;

class AddManualScanRequest extends OrganizerRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        /** @var Run $run */
        $run = $this->route('run');

        return [
            // Only a checkpoint of this runner's own competition.
            'checkpoint_id' => ['required', 'uuid', Rule::exists('checkpoints', 'id')->where('competition_id', $run->competition_id)],
            'note' => ['required', 'string', 'min:3', 'max:500'],
            // When the runner actually got there; never before they started or in the future.
            'scanned_at' => ['nullable', 'date', 'before_or_equal:now', 'after_or_equal:'.$run->started_at->toIso8601String()],
        ];
    }
}
