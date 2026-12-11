<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('competitions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->text('description')->nullable();
            $table->timestamp('date');
            $table->string('status')->default('inactive')->index();
            $table->string('type')->default('sequential');
            $table->string('start_mode')->default('per_runner');
            $table->unsignedSmallInteger('time_limit_minutes')->nullable();
            // App\Enums\LocationVisibility. New races hide checkpoint locations from runners unless chosen otherwise.
            $table->string('location_visibility')->default('never');
            // Penalties are a share of the checkpoint's own points, so one can never exceed what the checkpoint gives.
            $table->unsignedTinyInteger('location_penalty_percent')->default(50);
            $table->unsignedTinyInteger('hint_penalty_percent')->default(50);
            // Null = off. Otherwise a scan must be made within this many meters of the checkpoint.
            $table->unsignedSmallInteger('geofence_meters')->nullable();
            // The secret in the guest join link/QR. Null = guests cannot join this competition.
            $table->string('guest_token', 48)->nullable()->unique();
            $table->unsignedSmallInteger('guest_limit')->default(100);
            $table->timestamp('registration_closes_at')->nullable();
            $table->timestamp('started_at')->nullable(); // set when an organizer starts the race
            $table->timestamps();
            $table->softDeletes();
        });

        // The users table is created first (the framework's own migration), so the key to the competition a guest
        // joined through can only be added now that competitions exist.
        Schema::table('users', function (Blueprint $table) {
            $table->foreign('guest_of_competition_id')->references('id')->on('competitions')->nullOnDelete();
        });

        Schema::create('checkpoints', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('competition_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable(); // the clue
            // An optional second clue the runner can pay points to see. Null = this checkpoint has no extra hint.
            $table->text('hint')->nullable();
            $table->decimal('lat', 9, 6);
            $table->decimal('lon', 9, 6);
            $table->unsignedSmallInteger('order');
            $table->unsignedSmallInteger('points')->default(10);
            $table->string('qr_token')->unique(); // opaque payload of the printed QR, not the id
            $table->timestamps();

            $table->index(['competition_id', 'order']);
        });

        Schema::create('competitors', function (Blueprint $table) {
            $table->foreignUuid('competition_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('registered_at');

            $table->primary(['competition_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('competitors');
        Schema::dropIfExists('checkpoints');
        Schema::table('users', fn (Blueprint $table) => $table->dropForeign(['guest_of_competition_id']));
        Schema::dropIfExists('competitions');
    }
};
