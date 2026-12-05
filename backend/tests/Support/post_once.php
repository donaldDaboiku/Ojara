<?php

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$kernel = $app->make(Kernel::class);

$payload = json_decode((string) file_get_contents($argv[1]), true, 512, JSON_THROW_ON_ERROR);

$request = Request::create('/api/v1/journal-entries', 'POST', [], [], [], [
    'HTTP_AUTHORIZATION' => 'Bearer '.$payload['token'],
    'HTTP_ACCEPT' => 'application/json',
    'CONTENT_TYPE' => 'application/json',
    'HTTP_X_BUSINESS_ID' => (string) $payload['business_id'],
    'HTTP_IDEMPOTENCY_KEY' => $payload['key'],
], $payload['body']);

$response = $kernel->handle($request);
$kernel->terminate($request, $response);

fwrite(STDOUT, $response->getStatusCode()."\n".$response->getContent());
