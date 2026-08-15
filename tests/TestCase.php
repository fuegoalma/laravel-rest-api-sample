<?php

namespace Tests;

use App\Models\Album;
use App\Models\Photo;
use App\Models\Role;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Services\JwtService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Shared fixture helpers, mirroring the original Yii2 implementation's
 * tests/_support/BaseCest.php (fuegoalma/yii2-rest-api-sample).
 * The RBAC catalog (permissions/system roles) is migration-seeded reference
 * data — only the per-test rows are truncated between tests, and only
 * non-system roles are removed, so the suite never depends on rerunning
 * migrations between tests (only once, via `php artisan migrate --database=mysql_testing`).
 *
 * The fixture builders below go through the model factories in
 * database/factories/ so there is one fixture layer rather than two that
 * drift. They keep their own defaults rather than adopting the factories'
 * (a faker email, a real bcrypt hash), because tests assert on those exact
 * values; a test that wants *generated* data should call the factory itself.
 */
abstract class TestCase extends AppTestCase
{
    protected const string AUTH_USER_EMAIL = 'auth.user@example.com';

    /** id of the user every test is authenticated as */
    protected int $authUserId = 0;

    protected function setUp(): void
    {
        parent::setUp();

        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        DB::table('user_role')->truncate();
        DB::table('refresh_tokens')->truncate();
        DB::table('photos')->truncate();
        DB::table('albums')->truncate();
        DB::table('users')->truncate();
        // roles/permissions are migration-seeded reference data — only test-created roles go
        DB::table('roles')->where('is_system', false)->delete();
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        // rate-limiter counters must not leak between tests
        Cache::flush();

        $this->authenticate();
    }

    /**
     * All endpoints require a JWT, so every test runs as this user. It gets
     * the super_admin role so the shared CRUD tests are not blocked by RBAC;
     * tests about specific roles switch identity via actingAsUserWithRole().
     */
    protected function authenticate(): void
    {
        $this->authUserId = $this->insertUser([
            'first_name' => 'Auth',
            'last_name' => 'User',
            'email' => self::AUTH_USER_EMAIL,
        ]);
        $this->assignRole($this->authUserId, 'super_admin');

        $this->actingAsToken($this->authUserId);
    }

    /**
     * Issues a JWT for the given user and sends it with every subsequent
     * request made through $this->getJson()/postJson()/etc.
     */
    protected function actingAsToken(int $userId): void
    {
        $this->withToken(app(JwtService::class)->issue($userId));
    }

    /**
     * Inserts a fresh user, optionally with a role (null → base user without
     * roles), and authenticates as them. Returns the new user's id.
     */
    protected function actingAsUserWithRole(?string $role, array $overrides = []): int
    {
        $userId = $this->insertUser(array_merge(
            ['email' => 'actor.'.uniqid('', true).'@example.com'],
            $overrides
        ));

        if ($role !== null) {
            $this->assignRole($userId, $role);
        }

        $this->actingAsToken($userId);

        return $userId;
    }

    protected function assignRole(int $userId, string $role): void
    {
        DB::table('user_role')->insert(['user_id' => $userId, 'role_id' => $this->roleId($role)]);
    }

    /**
     * Inserts a custom (non-system) role with the given permission set and
     * returns its id.
     */
    protected function insertRole(string $name, array $permissions, array $overrides = []): int
    {
        $roleId = (int) Role::factory()->create(array_merge([
            'name' => $name,
            'description' => 'Test role',
        ], $overrides))->id;

        // The role_permission pivot keys on the permission NAME (see
        // Role::permissions()), and permissions are migration-seeded reference
        // data with no factory of their own, so the link rows stay raw.
        foreach ($permissions as $permission) {
            DB::table('role_permission')->insert(['role_id' => $roleId, 'permission_name' => $permission]);
        }

        return $roleId;
    }

    protected function roleId(string $role): int
    {
        return (int) Role::query()->where('name', $role)->value('id');
    }

    /**
     * User fixture with sensible defaults; pass only the fields the test cares about.
     */
    protected function insertUser(array $overrides = []): int
    {
        return (int) User::factory()->create(array_merge([
            'first_name' => 'John',
            'last_name' => 'Doe',
            'email' => 'john.doe@example.com',
            // deliberately not a real hash: tests that log in pass their own
            // via makePassword(), and the rest must never authenticate by luck
            'password_hash' => '$2y$13$hashedpassword',
        ], $overrides))->id;
    }

    /**
     * Raw insert for the link and token tables that have no model factory
     * (`user_role`, `role_permission`, `refresh_tokens`). Anything with a
     * factory goes through the builders above instead.
     */
    protected function insertRecord(string $table, array $data): int
    {
        return DB::table($table)->insertGetId($data);
    }

    protected function grabFromTable(string $table, array $condition): ?array
    {
        $row = DB::table($table)->where($condition)->first();

        return $row === null ? null : (array) $row;
    }

    protected function seeInTable(string $table, array $condition): void
    {
        $this->assertDatabaseHas($table, $condition);
    }

    protected function dontSeeInTable(string $table, array $condition): void
    {
        $this->assertDatabaseMissing($table, $condition);
    }

    protected function makePassword(string $plain): string
    {
        return User::getEncryptedPassword($plain);
    }

    /**
     * Album fixture with sensible defaults; pass only the fields the test
     * cares about. A missing owner gets a fresh user, so tests that don't
     * care who owns the album don't need to insert one themselves.
     */
    protected function insertAlbum(?int $ownerId = null, array $overrides = []): int
    {
        $ownerId ??= $this->insertUser(['email' => 'owner+'.uniqid('', true).'@example.com']);

        return (int) Album::factory()->create(array_merge([
            'user_id' => $ownerId,
            'title' => 'Album '.uniqid('', true),
        ], $overrides))->id;
    }

    /**
     * Photo fixture. ->uploaded() is PhotoFactory's SOURCE_PHOTO state, which
     * is what this helper has always inserted; the factory's own default is
     * SOURCE_SEED, for seeded demo rows.
     */
    protected function insertPhoto(int $albumId, array $overrides = []): int
    {
        return (int) Photo::factory()->uploaded()->create(array_merge([
            'album_id' => $albumId,
            'title' => 'Photo '.uniqid('', true),
            'file_name' => uniqid('', true).'.webp',
        ], $overrides))->id;
    }

    /**
     * Single source of truth for where uploaded photo files live under test
     * — delegates to the same policy production resolves through, so the two
     * can never drift apart.
     */
    protected function uploadRoot(): string
    {
        return AppServiceProvider::photoUploadRoot();
    }

    protected function albumDir(int $albumId): string
    {
        return $this->uploadRoot().'/'.$albumId;
    }

    /**
     * Writes a fixture file directly into an album's upload directory,
     * bypassing the upload endpoint. Returns the file's full path.
     */
    protected function createAlbumFile(int $albumId, string $fileName, string $contents = 'x'): string
    {
        $dir = $this->albumDir($albumId);
        @mkdir($dir, 0777, true);
        $path = $dir.'/'.$fileName;
        file_put_contents($path, $contents);

        return $path;
    }
}
