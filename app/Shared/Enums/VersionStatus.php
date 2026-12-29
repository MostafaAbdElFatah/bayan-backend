<?php

declare(strict_types=1);

namespace App\Shared\Enums;

use App\Shared\Traits\HasLocalizedEnum;

enum VersionStatus: int
{
    use HasLocalizedEnum;

    case Pending = 0;
    case Approved = 1;
    case Rejected = 2;
}
