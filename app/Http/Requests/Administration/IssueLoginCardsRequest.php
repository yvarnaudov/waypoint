<?php

namespace App\Http\Requests\Administration;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Bulk-issue printable login cards (long-lived QR logins) for a set of users. */
class IssueLoginCardsRequest extends OrganizerRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'user_ids' => ['required', 'array', 'min:1', 'max:100'],
            'user_ids.*' => ['uuid', 'distinct', Rule::exists('users', 'id')->whereNull('deleted_at')],
        ];
    }

    /** @return array<int, \Closure> */
    public function after(): array
    {
        return [function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $forbidden = User::whereIn('id', $this->input('user_ids'))->get()
                ->contains(fn (User $user) => Gate::forUser($this->user())->denies('manage', $user));

            if ($forbidden) {
                $validator->errors()->add('user_ids', __('You cannot issue login cards for these accounts.'));
            }
        }];
    }
}
