<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;
use App\Enums\Contracts\HasLabel;

enum MapasRegistrationStatus: int implements HasLabel
{
    use HasOptions;

    case PENDENTE = 1;
    case SUPLENTE = 8;
    case SELECIONADA = 10;

    public function label(): string
    {
        return match ($this) {
            self::PENDENTE => 'Pendente',
            self::SUPLENTE => 'Suplente',
            self::SELECIONADA => 'Selecionada',
        };
    }
}
