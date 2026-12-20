<?php

namespace App\Infrastructure\Http\Requests;

use App\Support\Filtering\QueryAllowlist;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Base request DTO. Access control is NOT done here (it lives in middleware), so authorize()
 * always passes. Fields that no rule names are rejected with a validation error naming the
 * field (whitelist + forbid-non-whitelisted), for both JSON bodies and query strings.
 */
abstract class ApiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    abstract public function rules(): array;

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $allowed = array_values(array_filter(
                array_keys($this->rules()),
                fn (string $field): bool => ! str_contains($field, '.'),
            ));
            foreach (QueryAllowlist::unknownKeys($this->all(), $allowed) as $field) {
                $validator->errors()->add($field, 'The '.$field.' field is not allowed.');
            }
        });
    }

    protected function optionalString(string $key): ?string
    {
        $value = $this->validated($key);

        return $value === null ? null : (string) $value;
    }

    protected function requiredString(string $key): string
    {
        return (string) $this->validated($key);
    }
}
