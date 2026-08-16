<?php

namespace Tests\Feature\Repositories;

use App\Repositories\PhotoRepository;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * BaseRepository's empty-input short-circuits. They exist so callers never
 * have to guard before calling — AlbumService::purgeAlbums() in particular
 * hands over whatever list it has, empty or not.
 *
 * (The viewRelations() default lives in BaseLayerDefaultsTest, since every
 * concrete repository overrides it.)
 */
class BaseRepositoryDefaultsTest extends TestCase
{
    public function testBatchInsertOfAnEmptyListIsANoOp(): void
    {
        $before = DB::table('photos')->count();

        app(PhotoRepository::class)->batchInsert([]);

        $this->assertSame($before, DB::table('photos')->count());
    }

    public function testDeletingByAnEmptyValueListReportsNoRowsAndTouchesNothing(): void
    {
        $albumId = $this->insertAlbum();
        $this->insertPhoto($albumId);

        $deleted = app(PhotoRepository::class)->deleteByAlbumIds([]);

        $this->assertSame(0, $deleted);
        $this->assertSame(1, DB::table('photos')->count());
    }
}
