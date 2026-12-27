<?php

declare(strict_types=1);

namespace App\Features\Categories\Enums;

enum CategoryType: int
{
    case Question = 1;
    case Answer = 2;
}
