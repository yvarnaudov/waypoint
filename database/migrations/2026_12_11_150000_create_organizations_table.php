<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Organizations own competitions and give people their role. Everything that already exists moves into one default
 * organization, keeping each person's role, so a site that stays single-tenant works exactly as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('slug')->unique();
            // Public: shown to anyone with a join link, so an address of the organization, not of a person.
            $table->string('contact_email')->nullable();
            $table->string('contact_phone', 50)->nullable();
            $table->timestamps();
        });

        // A person's role is per organization (App\Enums\Role): an organizer of one club can be a runner in another.
        Schema::create('organization_user', function (Blueprint $table) {
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('role')->default('competitor');
            $table->timestamps();

            $table->primary(['organization_id', 'user_id']);
        });

        Schema::table('users', function (Blueprint $table) {
            // Whoever runs the site: may create organizations. Gives no rights inside one.
            $table->boolean('is_platform_admin')->default(false)->after('role');
        });

        Schema::table('competitions', function (Blueprint $table) {
            $table->foreignUuid('organization_id')->nullable()->after('id');
        });

        $organizationId = (string) Str::uuid();
        DB::table('organizations')->insert([
            'id' => $organizationId,
            'name' => config('tenancy.default_organization'),
            'slug' => 'default',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('users')->orderBy('id')->select(['id', 'role'])->chunk(500, function ($users) use ($organizationId) {
            DB::table('organization_user')->insert($users->map(fn ($user) => [
                'organization_id' => $organizationId,
                'user_id' => $user->id,
                'role' => $user->role,
                'created_at' => now(),
                'updated_at' => now(),
            ])->all());
        });

        DB::table('users')->where('role', 'administrator')->update(['is_platform_admin' => true]);
        DB::table('competitions')->update(['organization_id' => $organizationId]);

        Schema::table('competitions', function (Blueprint $table) {
            $table->uuid('organization_id')->nullable(false)->change();
            $table->foreign('organization_id')->references('id')->on('organizations')->cascadeOnDelete();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('role');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role')->default('competitor')->after('password');
        });

        // Back to one role per person: the highest they hold anywhere.
        foreach (['competitor', 'organizer', 'administrator'] as $role) {
            DB::table('users')
                ->whereIn('id', DB::table('organization_user')->where('role', $role)->select('user_id'))
                ->update(['role' => $role]);
        }

        Schema::table('competitions', function (Blueprint $table) {
            $table->dropForeign(['organization_id']);
            $table->dropColumn('organization_id');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_platform_admin');
        });

        Schema::dropIfExists('organization_user');
        Schema::dropIfExists('organizations');
    }
};
