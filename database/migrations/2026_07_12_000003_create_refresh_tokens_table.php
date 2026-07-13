<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Stateful refresh tokens. Each row is one issued refresh token, stored
     * only as a SHA-256 hash (never the raw value). `family_id` groups the
     * rotation chain of a single login session (one device): rotating a
     * token revokes the old row and inserts a new one in the same family,
     * and presenting an already-revoked token means the family is
     * compromised (reuse detection). Deleting a user cascades to their
     * tokens.
     */
    public function up(): void
    {
        Schema::create('refresh_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            // SHA-256 hex digest of the opaque token (64 chars); the hot lookup.
            $table->string('token_hash', 64)->unique('uq_refresh_tokens_hash');
            // rotation-chain / login-session identifier
            $table->string('family_id', 64);
            $table->dateTime('expires_at');
            $table->dateTime('revoked_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('family_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('refresh_tokens');
    }
};
