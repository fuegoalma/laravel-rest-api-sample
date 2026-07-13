<?php

namespace Tests\Unit;

use App\Http\Requests\User\UserSearchRequest;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Validator;

/**
 * Exercises the shared ApiSearchRequest behaviour (sort parsing + whitelisting,
 * page-size bounds, filter building) through a concrete subclass, mirroring
 * the original SearchFormTest against UserSearchForm.
 */
class SearchFormTest extends TestCase
{
    // ==================== sort ====================

    public function testDefaultOrderWhenNoSortGiven(): void
    {
        [$request, $validator] = $this->makeRequest([]);

        $this->assertFalse($validator->fails());
        $this->assertSame(['id' => 'asc'], $request->criteria()->orderBy);
    }

    public function testDescendingSortIsParsed(): void
    {
        [$request, $validator] = $this->makeRequest(['sort' => '-email']);

        $this->assertFalse($validator->fails());
        $this->assertSame(['email' => 'desc'], $request->criteria()->orderBy);
    }

    public function testMultipleSortFieldsKeepOrderAndDirection(): void
    {
        [$request, $validator] = $this->makeRequest(['sort' => 'first_name,-id']);

        $this->assertFalse($validator->fails());
        $this->assertSame(
            ['first_name' => 'asc', 'id' => 'desc'],
            $request->criteria()->orderBy
        );
    }

    public function testUnknownSortAttributeIsRejected(): void
    {
        [, $validator] = $this->makeRequest(['sort' => 'password_hash']);

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('sort', $validator->errors()->toArray());
    }

    // ==================== per_page ====================

    public function testPerPageWithinRangeSetsPageSize(): void
    {
        [$request, $validator] = $this->makeRequest(['per_page' => '25']);

        $this->assertFalse($validator->fails());
        $this->assertSame(25, $request->criteria()->pageSize);
    }

    public function testMissingPerPageLeavesRepositoryDefault(): void
    {
        [$request, $validator] = $this->makeRequest([]);

        $this->assertFalse($validator->fails());
        $this->assertNull($request->criteria()->pageSize);
    }

    public function testPerPageAboveMaximumIsRejected(): void
    {
        [, $validator] = $this->makeRequest(['per_page' => '500']);

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('per_page', $validator->errors()->toArray());
    }

    // ==================== filters ====================

    public function testLoadedFilterBuildsLikeCondition(): void
    {
        [$request, $validator] = $this->makeRequest(['first_name' => 'Jo']);

        $this->assertFalse($validator->fails());
        $this->assertSame('Jo', $request->criteria()->likeFilters['first_name']);
    }

    /**
     * @return array{0: UserSearchRequest, 1: \Illuminate\Contracts\Validation\Validator}
     */
    private function makeRequest(array $query): array
    {
        $request = UserSearchRequest::create('/users', 'GET', $query);
        $request->setContainer($this->app);

        $validator = Validator::make($request->query(), $request->rules());
        $request->withValidator($validator);

        return [$request, $validator];
    }
}
