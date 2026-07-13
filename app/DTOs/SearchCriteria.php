<?php

namespace App\DTOs;

/**
 * Resolved list-query specification produced by a search FormRequest and
 * applied by a repository: forced route scoping, optional user filters,
 * ordering and page size. Keeps the repository free of request-parsing
 * concerns.
 */
readonly class SearchCriteria
{
    /**
     * @param array $scope forced conditions (e.g. route scoping) applied verbatim via where()
     * @param array<string, mixed> $filters exact-match user filters (empty/null/[] values are skipped)
     * @param array<string, mixed> $likeFilters partial-match (LIKE '%value%') user filters (empty/null values are skipped)
     * @param array<string, string> $orderBy attribute => 'asc'|'desc'
     * @param int|null $pageSize null → the repository default
     */
    public function __construct(
        public array $scope = [],
        public array $filters = [],
        public array $likeFilters = [],
        public array $orderBy = [],
        public ?int $pageSize = null,
    ) {
    }

    /**
     * Returns a copy scoped to the given forced conditions, so callers can
     * pin a criteria to a parent resource (e.g. photos to their album).
     */
    public function withScope(array $scope): self
    {
        return new self($scope, $this->filters, $this->likeFilters, $this->orderBy, $this->pageSize);
    }
}
