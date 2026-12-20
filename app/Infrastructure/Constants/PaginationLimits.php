<?php

namespace App\Infrastructure\Constants;

final class PaginationLimits
{
    public const DEFAULT_SIZE = 20;

    /** Larger requests are clamped to this, not rejected (FR-031). */
    public const MAX_SIZE = 100;

    public const SIZE_PARAM = 'size';

    public const CURSOR_PARAM = 'cursor';

    public const SORT_PARAM = 'sort';
}
