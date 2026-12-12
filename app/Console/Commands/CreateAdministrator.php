<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

use function Laravel\Prompts\password;

class CreateAdministrator extends Command
{
    protected $signature = 'app:create-admin {email} {name=Administrator} {--password= : Defaults to a prompt; pass it only for scripts}';

    protected $description = 'Create an administrator account (the first one on a fresh server), or promote an existing user. They administer the default organization and may create others.';

    public function handle(): int
    {
        $email = Str::lower($this->argument('email'));
        $user = User::withTrashed()->where('email', $email)->first();

        if ($user !== null) {
            $user->restore();
            $user->forceFill(['is_platform_admin' => true, 'email_verified_at' => $user->email_verified_at ?? now()])->save();
            $this->makeAdministrator($user);
            $this->info("{$email} is now an administrator.");

            return self::SUCCESS;
        }

        $password = $this->option('password') ?? password('Password (at least 8 characters)', required: true);

        if (strlen($password) < 8) {
            $this->error('The password must be at least 8 characters.');

            return self::FAILURE;
        }

        $user = new User(['name' => $this->argument('name'), 'email' => $email, 'password' => $password]);
        $user->email_verified_at = now();
        $user->password_set_at = now();
        $user->is_platform_admin = true;
        $user->save();
        $this->makeAdministrator($user);

        $this->info("Administrator {$email} created.");

        return self::SUCCESS;
    }

    private function makeAdministrator(User $user): void
    {
        $user->organizations()->syncWithoutDetaching([Organization::default()->getKey() => ['role' => Role::Administrator]]);
    }
}
