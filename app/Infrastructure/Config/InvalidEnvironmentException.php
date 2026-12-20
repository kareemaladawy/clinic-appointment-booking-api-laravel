<?php

namespace App\Infrastructure\Config;

use RuntimeException;

final class InvalidEnvironmentException extends RuntimeException
{
    /**
     * @param  list<array{variable: string, expected: string}>  $errors
     */
    public function __construct(public readonly array $errors)
    {
        parent::__construct('Invalid environment configuration: '.implode(', ', array_column($errors, 'variable')));
    }
}
