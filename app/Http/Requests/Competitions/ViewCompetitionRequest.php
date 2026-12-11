<?php

namespace App\Http\Requests\Competitions;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Base for route-only endpoints on a competition. Authorization runs the visibility policy through
 * the Gate so a hidden (draft) competition answers 404 instead of revealing that it exists.
 */
abstract class ViewCompetitionRequest extends FormRequest
{
    public function authorize(): bool
    {
        if ($this->user() === null) {
            return false;
        }

        Gate::forUser($this->user())->authorize('view', $this->route('competition'));

        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [];
    }
}
