<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One run per runner per competition. Splitting it from scans fixes the old
        // `ranking` table, whose NULL checkpoint_id "start row" could be duplicated.
        Schema::create('runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('competition_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->string('finish_reason', 20)->nullable(); // why the run was closed (App\Enums\RunEnd)
            $table->timestamp('disqualified_at')->nullable();
            $table->string('disqualified_reason')->nullable();
            // Anti-cheat: all scans must come from this device. Null = not bound to any phone: the next scan binds it.
            // An organizer resets it to null when a kid changes phone or browser.
            $table->uuid('device_token')->nullable();
            $table->timestamps();

            $table->unique(['competition_id', 'user_id']);
        });

        Schema::create('scans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('run_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('checkpoint_id')->constrained()->cascadeOnDelete();
            // Idempotency key chosen by the phone, so re-sending a queued scan never records it twice.
            $table->uuid('client_id')->nullable();
            $table->timestamp('scanned_at');
            $table->timestamp('received_at')->nullable(); // when the server actually heard about it
            $table->unsignedSmallInteger('points_awarded');
            $table->boolean('location_revealed')->default(false);
            $table->boolean('hint_revealed')->default(false);
            $table->boolean('manual')->default(false); // added by an organizer, not scanned
            $table->boolean('offline')->default(false); // made without a connection, uploaded later
            // How far from the checkpoint the phone said it was. Deliberately not the coordinates: they are a child's location.
            $table->unsignedInteger('distance_m')->nullable();
            $table->timestamps();

            $table->unique(['run_id', 'checkpoint_id']);
            $table->unique(['run_id', 'client_id']);
        });

        Schema::create('location_reveals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('run_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('checkpoint_id')->constrained()->cascadeOnDelete();
            $table->timestamp('revealed_at');

            $table->unique(['run_id', 'checkpoint_id']);
        });

        Schema::create('hint_reveals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('run_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('checkpoint_id')->constrained()->cascadeOnDelete();
            $table->timestamp('revealed_at');

            $table->unique(['run_id', 'checkpoint_id']);
        });

        // Every organizer correction is kept: who changed what, to whom, and why.
        Schema::create('run_corrections', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('run_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained()->nullOnDelete(); // the organizer
            $table->string('action'); // add_scan | remove_scan | finish | disqualify | reinstate
            $table->foreignUuid('checkpoint_id')->nullable()->constrained()->nullOnDelete();
            $table->text('note');
            $table->timestamp('created_at');

            $table->index(['run_id', 'created_at']);
        });

        // Revocable QR login cards for kids without email/password.
        Schema::create('login_tokens', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('token_hash')->unique();
            $table->boolean('single_use')->default(true); // on-screen codes are single use, printed cards are not
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('login_tokens');
        Schema::dropIfExists('run_corrections');
        Schema::dropIfExists('hint_reveals');
        Schema::dropIfExists('location_reveals');
        Schema::dropIfExists('scans');
        Schema::dropIfExists('runs');
    }
};
