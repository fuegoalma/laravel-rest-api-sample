<?php

namespace Tests\Feature\Console;

use App\Models\Photo;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The demo-data seeder, driven through its two commands. Exercised against the
 * real database on purpose: the whole of SeederService is batch inserts
 * followed by reading the generated ids back, so a mocked query would assert
 * nothing about the behaviour that matters.
 *
 * Note the fan-out: `seeder:create N` makes N users, then N albums per user
 * (N^2), then N photos per album (N^3). Keep N small in tests.
 */
class SeederCommandsTest extends TestCase
{
    /** users created by the seeder, i.e. excluding the authenticated fixture */
    private function seededUsers(): int
    {
        return DB::table('users')->where('id', '!=', $this->authUserId)->count();
    }

    public function testCreateSeedsUsersAlbumsAndPhotos(): void
    {
        $this->artisan('seeder:create', ['count' => 2])
            ->expectsOutputToContain('Seeded demo data.')
            ->assertSuccessful();

        $this->assertSame(2, $this->seededUsers());
        $this->assertSame(4, DB::table('albums')->count(), '2 albums per user');
        $this->assertSame(8, DB::table('photos')->count(), '2 photos per album');
    }

    public function testSeededPhotosAreMarkedAsSeedDataRatherThanUploads(): void
    {
        $this->artisan('seeder:create', ['count' => 1])->assertSuccessful();

        $this->assertSame(
            0,
            DB::table('photos')->where('source', '!=', Photo::SOURCE_SEED)->count()
        );
    }

    /**
     * Every seeded album must belong to a seeded user — this is what proves
     * the generated ids really were read back after the batch insert rather
     * than assumed.
     */
    public function testSeededAlbumsAreOwnedBySeededUsers(): void
    {
        $this->artisan('seeder:create', ['count' => 2])->assertSuccessful();

        $ownerIds = DB::table('albums')->distinct()->pluck('user_id')->all();
        $seededIds = DB::table('users')->where('id', '!=', $this->authUserId)->pluck('id')->all();

        sort($ownerIds);
        sort($seededIds);
        $this->assertSame($seededIds, $ownerIds);
    }

    public function testCreateDefaultsToTenWhenNoCountIsGiven(): void
    {
        $this->artisan('seeder:create')->assertSuccessful();

        $this->assertSame(10, $this->seededUsers());
    }

    public function testClearRemovesUsersAndCascadesToAlbumsAndPhotos(): void
    {
        $this->artisan('seeder:create', ['count' => 2])->assertSuccessful();

        $this->artisan('seeder:clear')
            ->expectsOutputToContain('Cleared seeded data.')
            ->assertSuccessful();

        $this->assertSame(0, DB::table('users')->count());
        $this->assertSame(0, DB::table('albums')->count(), 'FK cascade');
        $this->assertSame(0, DB::table('photos')->count(), 'FK cascade');
    }
}
