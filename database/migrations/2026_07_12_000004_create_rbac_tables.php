<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Flat RBAC storage (no role hierarchy / inheritance):
     *
     * - `permissions` — the catalog of permission names checked by the code.
     *   Rows are added/changed only via migrations (their lifecycle is the
     *   code's lifecycle). What a user may do with their OWN records is not a
     *   permission at all — it's granted implicitly by ownership.
     * - `roles` — a named flat set of permissions, composed dynamically
     *   through the API by a role manager; `is_system` protects the seeded
     *   roles from deletion/renaming.
     * - `role_permission` / `user_role` — the many-to-many links. A user may
     *   hold several roles; their effective permissions are the union.
     */
    public function up(): void
    {
        Schema::create('permissions', function (Blueprint $table) {
            $table->string('name', 64)->primary();
            $table->string('description')->default('');
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 64);
            $table->string('description')->default('');
            $table->boolean('is_system')->default(false);

            $table->unique('name', 'uq_roles_name');
        });

        Schema::create('role_permission', function (Blueprint $table) {
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->string('permission_name', 64);
            $table->foreign('permission_name')->references('name')->on('permissions')->cascadeOnDelete();

            $table->primary(['role_id', 'permission_name']);
        });

        Schema::create('user_role', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();

            $table->primary(['user_id', 'role_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_role');
        Schema::dropIfExists('role_permission');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('permissions');
    }
};
