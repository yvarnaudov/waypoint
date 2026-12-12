<?php

namespace App\Http\Requests\Administration;

use App\Models\Competition;
use App\Models\Run;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Base for administration endpoints: organizers only. An endpoint on one competition (or one of its runs) needs an
 * organizer of that competition's organization, whichever organization is being worked in.
 */
abstract class OrganizerRequest extends FormRequest
{
    public function authorize(): bool
    {
        $competition = $this->route('competition');
        $run = $this->route('run');

        if ($run instanceof Run) {
            $competition = $run->competition;
        }

        return $this->user()?->can('manage', $competition instanceof Competition ? $competition : Competition::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }
}
