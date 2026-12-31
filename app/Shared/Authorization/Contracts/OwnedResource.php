<?php

declare(strict_types=1);

namespace App\Shared\Authorization\Contracts;

interface OwnedResource
{
    /**
     * Get the identifier of the user who owns this resource.
     */
    public function getOwnerId(): ?int;
}
