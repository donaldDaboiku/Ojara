<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class IdempotencyDiscard extends RuntimeException
{
    public function __construct(public readonly Response $response)
    {
        parent::__construct('The failed response is not stored.');
    }
}
