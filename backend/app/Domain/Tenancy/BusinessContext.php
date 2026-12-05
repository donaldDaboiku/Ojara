<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

class BusinessContext
{
    public ?int $id = null;

    public function set(int $id): void
    {
        $this->id = $id;
    }

    public function clear(): void
    {
        $this->id = null;
    }
}
