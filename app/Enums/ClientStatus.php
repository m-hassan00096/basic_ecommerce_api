<?php

namespace App\Enums;

enum ClientStatus: int
{
    case Suspended = 0;
    case Active = 1;
}
