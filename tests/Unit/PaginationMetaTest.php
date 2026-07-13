<?php

namespace Tests\Unit;

use App\DTOs\PaginationMeta;
use Illuminate\Pagination\LengthAwarePaginator;
use PHPUnit\Framework\TestCase;

class PaginationMetaTest extends TestCase
{
    private function paginator(int $itemCount, int $pageSize, int $currentPage): LengthAwarePaginator
    {
        $offset = ($currentPage - 1) * $pageSize;
        $items = array_slice(array_fill(0, $itemCount, ['id' => 1]), $offset, $pageSize);

        return new LengthAwarePaginator($items, $itemCount, $pageSize, $currentPage);
    }

    public function testLastPartialPageReportsCorrectRange(): void
    {
        // 25 items, 10 per page -> 3 pages; last page (3) holds 5 items.
        $meta = PaginationMeta::fromPaginator($this->paginator(25, 10, 3))->toArray();

        $this->assertSame([
            'total' => 25,
            'per_page' => 10,
            'current_page' => 3,
            'last_page' => 3,
            'from' => 21,
            'to' => 25,
        ], $meta);
    }

    public function testOutOfRangePageReportsEmptyRangeButRequestedPage(): void
    {
        // Requesting page 5 when only 3 pages exist must not clamp.
        $meta = PaginationMeta::fromPaginator($this->paginator(25, 10, 5))->toArray();

        $this->assertSame([
            'total' => 25,
            'per_page' => 10,
            'current_page' => 5,
            'last_page' => 3,
            'from' => 0,
            'to' => 0,
        ], $meta);
    }

    public function testEmptyDatasetReportsZeroRange(): void
    {
        $meta = PaginationMeta::fromPaginator($this->paginator(0, 10, 1))->toArray();

        $this->assertSame([
            'total' => 0,
            'per_page' => 10,
            'current_page' => 1,
            'last_page' => 0,
            'from' => 0,
            'to' => 0,
        ], $meta);
    }
}
