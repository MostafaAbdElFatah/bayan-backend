<?php

declare(strict_types=1);

namespace App\Shared\Enums;

use App\Shared\Traits\HasLocalizedEnum;

enum RateLimiterType: string
{
    use HasLocalizedEnum;

    case PUBLIC_READ = 'public-read';
    case AUTHENTICATED_WRITE = 'authenticated-write';
    case AUTH = 'auth';

    /**
     * Build the throttle middleware string for this rate limiter.
     */
    public function middleware(): string
    {
        return 'throttle:'.$this->value;
    }
}
