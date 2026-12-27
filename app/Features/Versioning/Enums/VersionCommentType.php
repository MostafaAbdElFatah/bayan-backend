<?php

declare(strict_types=1);

namespace App\Features\Versioning\Enums;

enum VersionCommentType: string
{
    case General = 'general';
    case ChangeRequest = 'change_request';
    case Rejection = 'rejection';
}
