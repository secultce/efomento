<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;
use App\Enums\Contracts\HasLabel;

enum MapasOpportunityStatus: int implements HasLabel
{
    use HasOptions;

    case FASE = -1;

    public function label(): string
    {
        return match ($this) {
            self::FASE => 'Fase',
        };
    }
}
