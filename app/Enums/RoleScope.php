<?php

namespace App\Enums;

enum RoleScope: string
{
    case Global = 'global';
    case Tenant = 'tenant';
    case Branch = 'branch';
}
