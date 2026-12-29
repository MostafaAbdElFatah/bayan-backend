<?php

declare(strict_types=1);

namespace App\Shared\Enums;

use App\Shared\Traits\HasLocalizedEnum;

enum TextDirection: int
{
    use HasLocalizedEnum;

    case Rtl = 0;
    case Ltr = 1;
}
