<?php

declare(strict_types=1);

namespace App\Shared\Enums;

use App\Shared\Traits\HasLocalizedEnum;

enum RoleName: string
{
    use HasLocalizedEnum;

    case SuperAdmin = 'super-admin';
    case Admin = 'admin';
    case Reviewer = 'reviewer';
    case Translator = 'translator';
    case User = 'user';
}
