<?php

declare(strict_types=1);

namespace App\Shared\Enums;

enum RoleName: string
{
    case SuperAdmin = 'super-admin';
    case Admin = 'admin';
    case Reviewer = 'reviewer';
    case Translator = 'translator';
    case User = 'user';
}
