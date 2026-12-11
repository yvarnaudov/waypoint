<?php

namespace App\Http\Requests\Administration;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Create (POST) and update (PUT) a user. The email is optional: kids can be QR-only accounts. */
class SaveUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();
        $target = $this->route('user');

        if ($actor === null || ! $actor->isOrganizer()) {
            return false;
        }

        // Updating: the actor must be allowed to manage this account.
        return ! $target instanceof User || Gate::forUser($actor)->allows('manage', $target);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower(trim($this->input('email'))) ?: null]);
        }
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $target = $this->route('user');

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($target instanceof User ? $target->id : null)],
            'phone' => ['nullable', 'string', 'max:50'],
            'role' => ['sometimes', Rule::enum(Role::class)],
        ];
    }

    /** @return array<int, \Closure> */
    public function after(): array
    {
        return [function ($validator) {
            // Invalid values are already reported by the `role` rule; only judge real roles here.
            $role = is_string($this->input('role')) ? Role::tryFrom($this->input('role')) : null;

            if ($role !== null && Gate::forUser($this->user())->denies('assign-role', $role)) {
                $validator->errors()->add('role', __('You cannot assign this role.'));
            }
        }];
    }
}
