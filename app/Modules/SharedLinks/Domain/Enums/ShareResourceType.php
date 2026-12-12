<?php

namespace App\Modules\SharedLinks\Domain\Enums;

enum ShareResourceType: string
{
    case FOLDER = 'folder';
    case FILE = 'file';
}
