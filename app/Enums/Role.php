<?php

namespace App\Enums;

enum Role: string
{
    case Administrator = 'administrator';
    case Organizer = 'organizer';
    case Competitor = 'competitor';

    public function label(): string
    {
        return __($this->value);
    }
}
