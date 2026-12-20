<?php

namespace App\Infrastructure\Http\Requests;

use App\Infrastructure\Constants\PaginationLimits;

/**
 * Base for list endpoints: `size` (>= 1; values above the maximum are clamped later, not
 * rejected) and an opaque `cursor`. Subclasses add their allowlisted filters and sorts.
 */
abstract class ListRequest extends ApiRequest
{
    /** @return array<string, mixed> */
    protected function paginationRules(): array
    {
        return [
            PaginationLimits::SIZE_PARAM => ['sometimes', 'integer', 'min:1'],
            PaginationLimits::CURSOR_PARAM => ['sometimes', 'string', 'max:1024'],
        ];
    }

    public function size(): ?int
    {
        $size = $this->validated(PaginationLimits::SIZE_PARAM);

        return $size === null ? null : (int) $size;
    }

    public function cursor(): ?string
    {
        return $this->optionalString(PaginationLimits::CURSOR_PARAM);
    }
}
