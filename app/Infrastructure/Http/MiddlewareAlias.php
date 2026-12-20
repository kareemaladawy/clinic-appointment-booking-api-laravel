<?php

namespace App\Infrastructure\Http;

/** Route middleware aliases, registered in bootstrap/app.php. */
final class MiddlewareAlias
{
    public const AUTHENTICATE = 'auth.jwt';

    public const ROLE = 'role';

    public const UUID_PARAMS = 'uuid.params';

    public const OWNS = 'owns';

    public const RATE_LIMIT = 'rate.limit';

    public const IDEMPOTENT = 'idempotent';

    public const PARAMETER_SEPARATOR = ':';

    public const LIST_SEPARATOR = ',';

    /** @param list<string> $parameters */
    public static function with(string $alias, array $parameters): string
    {
        return $alias.self::PARAMETER_SEPARATOR.implode(self::LIST_SEPARATOR, $parameters);
    }
}
