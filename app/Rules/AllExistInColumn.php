<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Model;

/**
 * Every element of the array value must already exist in $column on the
 * given model's table — used to reject role/permission composition payloads
 * that reference a catalog name the code doesn't recognize.
 */
class AllExistInColumn implements ValidationRule
{
    /**
     * @param class-string<Model> $modelClass
     */
    public function __construct(
        private readonly string $modelClass,
        private readonly string $column,
        private readonly string $message,
    ) {
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $names = array_unique(array_map('strval', (array) $value));

        if ($names === []) {
            return;
        }

        $modelClass = $this->modelClass;
        $known = $modelClass::query()->whereIn($this->column, $names)->count();

        if ($known !== count($names)) {
            $fail($this->message);
        }
    }
}
