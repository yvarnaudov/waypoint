<?php

namespace App\Enums;

enum CompetitionStatus: string
{
    case Inactive = 'inactive';   // draft, hidden from competitors
    case Active = 'active';       // open for registration
    case Started = 'started';     // live
    case Finished = 'finished';   // results final

    public function label(): string
    {
        return __($this->value);
    }
}
