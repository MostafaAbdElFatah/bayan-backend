<?php

declare(strict_types=1);

namespace App\Features\Categories\Enums;

use App\Shared\Traits\HasLocalizedEnum;

enum CategoryType: int
{
    use HasLocalizedEnum;

    case Question = 1;
    case Answer = 2;
}
