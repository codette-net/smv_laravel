<?php

namespace App\Enums;

enum ApplyClickType: string
{
    case External = 'external_click';
    case Email = 'email_click';
}
