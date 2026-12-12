<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class CreateOrganization extends Command
{
    protected $signature = 'app:create-organization {name} {admin-email : An existing account (they register first); it becomes the organization\'s administrator}';

    protected $description = 'Create an organization on a multi-tenant site and give it its first administrator';

    public function handle(): int
    {
        $email = Str::lower($this->argument('admin-email'));
        $admin = User::where('email', $email)->first();

        if ($admin === null) {
            $this->error("No account uses {$email}. They need to register first.");

            return self::FAILURE;
        }

        $slug = Str::slug($this->argument('name'));

        if ($slug === '' || Organization::where('slug', $slug)->exists()) {
            $this->error('Choose another name: an organization with this name already exists, or the name has no letters or digits.');

            return self::FAILURE;
        }

        $organization = Organization::create(['name' => $this->argument('name'), 'slug' => $slug]);
        $admin->organizations()->attach($organization, ['role' => Role::Administrator]);

        $this->info("{$organization->name} created, administered by {$email}.");

        return self::SUCCESS;
    }
}
