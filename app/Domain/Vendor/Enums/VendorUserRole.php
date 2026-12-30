<?php

namespace App\Domain\Vendor\Enums;

enum VendorUserRole: string
{
    case Owner = 'owner';
    case Staff = 'staff';
}
