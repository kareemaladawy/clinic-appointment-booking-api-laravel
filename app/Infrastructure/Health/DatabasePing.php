<?php

namespace App\Infrastructure\Health;

use App\Infrastructure\Config\AppConfig;
use Illuminate\Database\ConnectionInterface;

final class DatabasePing implements Pingable
{
    public const NAME = 'database';

    public function __construct(
        private readonly ConnectionInterface $connection,
        private readonly AppConfig $config,
    ) {}

    public function name(): string
    {
        return self::NAME;
    }

    public function ping(): void
    {
        // statement_timeout bounds a hung server; SET LOCAL lasts only for this transaction.
        $this->connection->transaction(function (): void {
            $this->connection->statement('SET LOCAL statement_timeout = '.$this->config->healthCheckTimeoutMs());
            $this->connection->select('SELECT 1');
        });
    }
}
