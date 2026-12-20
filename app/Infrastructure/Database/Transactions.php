<?php

namespace App\Infrastructure\Database;

use Closure;
use Illuminate\Database\ConnectionInterface;

/**
 * Runs a unit of work in one database transaction. Repositories share the connection, so
 * every query inside the callback (across services) joins the transaction; nested calls
 * become savepoints. Injected so services can be unit tested without a database.
 */
class Transactions
{
    public function __construct(private readonly ConnectionInterface $connection) {}

    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public function run(Closure $work): mixed
    {
        return $this->connection->transaction($work);
    }
}
