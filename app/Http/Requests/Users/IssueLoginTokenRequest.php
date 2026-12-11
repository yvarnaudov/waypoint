<?php

namespace App\Http\Requests\Users;

use App\Enums\Role;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Organizers may issue login QR codes for competitor accounts only; administrators for anyone.
 * Without this an organizer could scan an administrator's code and take over that account.
 */
class IssueLoginTokenRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();
        $target = $this->route('user');

        if ($actor === null) {
            return false;
        }

        return $actor->isAdmin() || ($actor->isOrganizer() && $target->role === Role::Competitor);
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            // Printed cards live 90 days; on-screen codes are single-use and expire in 5 minutes.
            'printed' => ['sometimes', 'boolean'],
        ];
    }
}
