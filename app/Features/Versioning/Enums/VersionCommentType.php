<?php

declare(strict_types=1);

namespace App\Features\Versioning\Enums;

use App\Shared\Traits\HasLocalizedEnum;

enum VersionCommentType: int
{
    use HasLocalizedEnum;

    case General = 0;
    case ChangeRequest = 1;
    case Rejection = 2;
}
