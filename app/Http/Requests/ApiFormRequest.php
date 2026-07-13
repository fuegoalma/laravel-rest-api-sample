<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

/**
 * Base class for request validation forms. Authorization is a separate
 * concern handled by {@see \App\Contracts\Service\AccessControlInterface} in
 * the controller, not here — every form request always authorizes.
 *
 * `validated()` already returns only the keys actually present in the
 * request body (Laravel excludes untouched optional fields from it), which
 * is exactly Yii2's `validatedData()` "only present attributes" semantics —
 * so partial (PATCH-style) updates stay partial with no extra plumbing.
 */
abstract class ApiFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Prefixes each field's rule list with a presence rule ('required' for
     * create, 'sometimes' for a partial update), so create/update requests
     * can share one field-shape declaration instead of redeclaring it.
     *
     * @param array<string, array<int, mixed>> $fields
     *
     * @return array<string, array<int, mixed>>
     */
    protected function withPresence(string $presence, array $fields): array
    {
        return array_map(static fn (array $rules) => [$presence, ...$rules], $fields);
    }

    /**
     * A `unique` rule that excludes the record being updated (identified by
     * the route's `id` segment) — the "unique except self" idiom every
     * update-form uniqueness check needs.
     */
    protected function uniqueIgnoringSelf(string $table, string $column): Unique
    {
        return Rule::unique($table, $column)->ignore($this->route('id'));
    }
}
