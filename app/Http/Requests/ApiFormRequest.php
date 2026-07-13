<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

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
}
