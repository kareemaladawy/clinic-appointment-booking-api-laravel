<?php

/**
 * Child process for ConcurrencyTest: boots the app and sends ONE request through the real HTTP
 * kernel, at a shared start instant, so many processes hit Postgres at the same moment.
 *
 * Usage: php http_worker.php <spec.json>
 * spec: { startAt: float unix seconds, method, uri, token, body }
 * Prints: { "status": int, "body": mixed }
 */

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

require __DIR__.'/../../vendor/autoload.php';

$spec = json_decode((string) file_get_contents($argv[1]), true, 512, JSON_THROW_ON_ERROR);

$app = require __DIR__.'/../../bootstrap/app.php';
$kernel = $app->make(Kernel::class);

while (microtime(true) < $spec['startAt']) {
    usleep(500);
}

$request = Request::create($spec['uri'], $spec['method'], [], [], [], [
    'HTTP_AUTHORIZATION' => 'Bearer '.$spec['token'],
    'HTTP_ACCEPT' => 'application/json',
    'CONTENT_TYPE' => 'application/json',
], json_encode($spec['body'] ?? new stdClass, JSON_THROW_ON_ERROR));

$response = $kernel->handle($request);
fwrite(STDOUT, json_encode(['status' => $response->getStatusCode(), 'body' => json_decode((string) $response->getContent(), true)]));
$kernel->terminate($request, $response);
