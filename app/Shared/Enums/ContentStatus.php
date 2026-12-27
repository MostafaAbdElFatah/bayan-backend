<?php

declare(strict_types=1);

namespace App\Shared\Enums;

enum ContentStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
}
