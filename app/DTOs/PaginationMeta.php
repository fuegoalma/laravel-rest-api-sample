<?php

namespace App\DTOs;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

readonly class PaginationMeta
{
    public function __construct(
        public int $total,
        public int $per_page,
        public int $current_page,
        public int $last_page,
        public int $from,
        public int $to,
    ) {
    }

    public static function fromPaginator(LengthAwarePaginator $paginator): self
    {
        $total = $paginator->total();

        return new self(
            total: $total,
            per_page: $paginator->perPage(),
            current_page: $paginator->currentPage(),
            // Laravel's own paginator clamps this to a minimum of 1 even when
            // there are zero results; report 0 pages for zero results instead,
            // matching the original Yii2 API's pagination shape.
            last_page: $total === 0 ? 0 : $paginator->lastPage(),
            from: $paginator->firstItem() ?? 0,
            to: $paginator->lastItem() ?? 0,
        );
    }

    public function toArray(): array
    {
        return [
            'total' => $this->total,
            'per_page' => $this->per_page,
            'current_page' => $this->current_page,
            'last_page' => $this->last_page,
            'from' => $this->from,
            'to' => $this->to,
        ];
    }
}
