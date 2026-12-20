<?php

namespace App\Infrastructure\Http\Rules;

use App\Support\Time\IsoTime;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Throwable;

/** ISO-8601 timestamp that carries an offset or `Z`; local times without an offset are ambiguous. */
final class IsoDateTime implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! IsoTime::hasOffset($value)) {
            $fail('The :attribute must be an ISO-8601 timestamp with an offset or Z.');

            return;
        }
        try {
            IsoTime::parse($value);
        } catch (Throwable) {
            $fail('The :attribute must be a valid ISO-8601 timestamp.');
        }
    }
}
