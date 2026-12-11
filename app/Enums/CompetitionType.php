<?php

namespace App\Enums;

use App\Competitions\Rules\CompetitionRules;
use App\Competitions\Rules\FreeOrderRules;
use App\Competitions\Rules\SequentialRules;

enum CompetitionType: string
{
    case Sequential = 'sequential';
    case FreeOrder = 'free_order';

    /** The strategy holding every type-specific rule. A new type = a new case + a new rules class. */
    public function rules(): CompetitionRules
    {
        return match ($this) {
            self::Sequential => new SequentialRules(),
            self::FreeOrder => new FreeOrderRules(),
        };
    }

    public function label(): string
    {
        return __($this->value);
    }
}
