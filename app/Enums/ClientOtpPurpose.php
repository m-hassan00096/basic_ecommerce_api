<?php

namespace App\Enums;

enum ClientOtpPurpose: string
{
    case Registration = 'registration';
    case Activation = 'activation';
    case Recovery = 'recovery';
    case EmailChange = 'emailChange';
}
