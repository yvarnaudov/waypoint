<?php

namespace App\Enums;

enum StartMode: string
{
    case PerRunner = 'per_runner';
    case Mass = 'mass';
}
