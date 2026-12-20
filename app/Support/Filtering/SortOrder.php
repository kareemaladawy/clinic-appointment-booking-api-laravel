<?php

namespace App\Support\Filtering;

/** A sort parsed from an allowlist: "startsAt" ascending, "-startsAt" descending. */
final readonly class SortOrder
{
    public const DESCENDING_PREFIX = '-';

    public function __construct(
        public string $name,
        public string $column,
        public bool $descending,
    ) {}

    /**
     * @param  array<string, string>  $allowed  public sort name => SQL column
     * @return list<string> every accepted value, ascending and descending
     */
    public static function acceptedValues(array $allowed): array
    {
        $values = [];
        foreach (array_keys($allowed) as $name) {
            $values[] = $name;
            $values[] = self::DESCENDING_PREFIX.$name;
        }

        return $values;
    }

    /**
     * @param  array<string, string>  $allowed  public sort name => SQL column
     */
    public static function parse(?string $raw, array $allowed, string $default): ?self
    {
        $raw ??= $default;
        $descending = str_starts_with($raw, self::DESCENDING_PREFIX);
        $name = $descending ? substr($raw, strlen(self::DESCENDING_PREFIX)) : $raw;
        if (! array_key_exists($name, $allowed)) {
            return null;
        }

        return new self($name, $allowed[$name], $descending);
    }

    public function direction(): string
    {
        return $this->descending ? 'desc' : 'asc';
    }

    public function canonical(): string
    {
        return ($this->descending ? self::DESCENDING_PREFIX : '').$this->name;
    }
}
