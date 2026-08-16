<?php

namespace Tests\Feature;

use App\Http\Requests\Search\ApiSearchRequest;
use App\Models\Album;
use App\Repositories\BaseRepository;
use Tests\TestCase;

/**
 * Template-method defaults on the shared base classes.
 *
 * Every resource in the app happens to override these, so nothing in the
 * production code reaches them today — but they are the contract a new
 * resource is written against: a repository that eager-loads nothing and a
 * search form that filters on nothing must both work without boilerplate.
 * The throwaway subclasses below are what a minimal new resource looks like.
 */
class BaseLayerDefaultsTest extends TestCase
{
    public function testARepositoryThatDeclaresNoViewRelationsStillLoadsARecord(): void
    {
        $repository = new class () extends BaseRepository {
            protected function modelClass(): string
            {
                return Album::class;
            }
        };

        $albumId = $this->insertAlbum(null, ['title' => 'Bare']);
        $album = $repository->findById($albumId);

        $this->assertNotNull($album);
        $this->assertSame('Bare', $album->title);
        $this->assertFalse($album->relationLoaded('photos'), 'the default must eager-load nothing');
    }

    public function testASearchFormThatDeclaresNoFiltersValidatesAndProducesEmptyCriteria(): void
    {
        $request = new class () extends ApiSearchRequest {
            protected function sortableAttributes(): array
            {
                return ['id'];
            }
        };

        $request->merge(['sort' => '-id']);
        $request->setContainer(app())->validateResolved();

        $criteria = $request->criteria();

        $this->assertSame(['id' => 'desc'], $criteria->orderBy);
        $this->assertSame([], $criteria->filters, 'no exactAttributes declared');
        $this->assertSame([], $criteria->likeFilters, 'no likeAttributes declared');
    }
}
