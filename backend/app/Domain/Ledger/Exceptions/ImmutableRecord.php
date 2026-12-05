<?php

declare(strict_types=1);

namespace App\Domain\Ledger\Exceptions;

use RuntimeException;

class ImmutableRecord extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Posted journal records cannot be changed.');
    }
}
