<?php

declare(strict_types=1);

namespace App\Features\Answers\Enums;

use App\Shared\Traits\HasLocalizedEnum;

enum MethodologyType: int
{
    use HasLocalizedEnum;

    case Descriptive = 1;
    case Experimental = 2;
    case Analytical = 3;
    case Comparative = 4;
    case Historical = 5;
    case Inductive = 6;
    case Deductive = 7;
}
