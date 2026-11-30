<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** How open a company is to remote developers, as far as I know. */
enum RemotePolicy: string implements HasColor, HasLabel
{
    case Remote = 'remote';
    case Hybrid = 'hybrid';
    case Office = 'office';
    case Unknown = 'unknown';

    public function getLabel(): string
    {
        return match ($this) {
            self::Remote => 'Remote-friendly',
            self::Hybrid => 'Hybrid',
            self::Office => 'Office / relocation',
            self::Unknown => 'Unknown',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Remote => 'success',
            self::Hybrid => 'warning',
            self::Office => 'danger',
            self::Unknown => 'gray',
        };
    }
}
