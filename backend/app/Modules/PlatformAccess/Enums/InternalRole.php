<?php

namespace App\Modules\PlatformAccess\Enums;

enum InternalRole: string
{
    case SuperAdmin = 'super_admin';
    case Support = 'support';
    case Operations = 'operations';
    case Finance = 'finance';
}
