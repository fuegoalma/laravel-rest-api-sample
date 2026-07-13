<?php

namespace App\Http\Requests\Search;

use App\DTOs\SearchCriteria;
use App\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Validator;

/**
 * Base class for list-query request forms ("search requests"). Validates the
 * query-string params of an index endpoint and turns them into a
 * {@see SearchCriteria} for the repository.
 *
 * Supported params:
 *  - `sort`      comma-separated attribute list, `-` prefix for descending
 *                (e.g. `-created_at,title`); only whitelisted attributes allowed
 *  - `per_page`  page size, 1..MAX_PAGE_SIZE
 *  - one param per filterable attribute (partial match for {@see likeAttributes()},
 *    exact match for {@see exactAttributes()})
 *
 * Concrete subclasses declare their filterable attributes' validation rules
 * via {@see filterRules()} and list them in {@see likeAttributes()} /
 * {@see exactAttributes()} and in {@see sortableAttributes()}.
 */
abstract class ApiSearchRequest extends ApiFormRequest
{
    protected const int MAX_PAGE_SIZE = 100;

    public function rules(): array
    {
        return array_merge([
            'sort' => ['nullable', 'string'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_PAGE_SIZE],
        ], $this->filterRules());
    }

    /**
     * Validation rules for this resource's filterable attributes.
     */
    protected function filterRules(): array
    {
        return [];
    }

    /**
     * Attributes clients may sort by. Anything outside this list is rejected.
     *
     * @return string[]
     */
    abstract protected function sortableAttributes(): array;

    /**
     * Filterable attributes matched with a partial (LIKE) search.
     *
     * @return string[]
     */
    protected function likeAttributes(): array
    {
        return [];
    }

    /**
     * Filterable attributes matched exactly.
     *
     * @return string[]
     */
    protected function exactAttributes(): array
    {
        return [];
    }

    /**
     * Ordering applied when the request specifies no (valid) `sort`.
     *
     * @return array<string, string>
     */
    protected function defaultOrder(): array
    {
        return ['id' => 'asc'];
    }

    /**
     * Rejects any `sort` field that is not whitelisted.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            foreach (array_keys($this->parseSort()) as $field) {
                if (!in_array($field, $this->sortableAttributes(), true)) {
                    $validator->errors()->add('sort', "Sorting by \"{$field}\" is not supported.");
                }
            }
        });
    }

    public function criteria(): SearchCriteria
    {
        return new SearchCriteria(
            filters: $this->exactFilters(),
            likeFilters: $this->likeFiltersData(),
            orderBy: $this->orderBy(),
            pageSize: $this->pageSize(),
        );
    }

    private function exactFilters(): array
    {
        $filters = [];
        foreach ($this->exactAttributes() as $attribute) {
            $filters[$attribute] = $this->input($attribute);
        }

        return $filters;
    }

    private function likeFiltersData(): array
    {
        $filters = [];
        foreach ($this->likeAttributes() as $attribute) {
            $filters[$attribute] = $this->input($attribute);
        }

        return $filters;
    }

    /**
     * @return array<string, string> whitelisted attribute => sort direction,
     *                                falling back to the default order
     */
    private function orderBy(): array
    {
        $orderBy = array_filter(
            $this->parseSort(),
            fn (string $field) => in_array($field, $this->sortableAttributes(), true),
            ARRAY_FILTER_USE_KEY
        );

        return $orderBy !== [] ? $orderBy : $this->defaultOrder();
    }

    /**
     * Parses the raw `sort` string into an ordered attribute => direction map,
     * without applying the whitelist (that is {@see withValidator()}'s job).
     *
     * @return array<string, string>
     */
    private function parseSort(): array
    {
        $orderBy = [];
        foreach (explode(',', (string) $this->input('sort')) as $field) {
            $field = trim($field);
            if ($field === '') {
                continue;
            }
            $descending = str_starts_with($field, '-');
            $orderBy[ltrim($field, '-')] = $descending ? 'desc' : 'asc';
        }

        return $orderBy;
    }

    private function pageSize(): ?int
    {
        $perPage = $this->input('per_page');

        return $perPage !== null && $perPage !== '' ? (int) $perPage : null;
    }
}
