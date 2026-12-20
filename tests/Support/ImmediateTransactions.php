<?php

namespace Tests\Support;

use App\Infrastructure\Database\Transactions;
use Closure;

/** Runs the unit of work inline, for service unit tests without a database. */
final class ImmediateTransactions extends Transactions
{
    public function __construct() {}

    public function run(Closure $work): mixed
    {
        return $work();
    }
}
