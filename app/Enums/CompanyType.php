<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** What kind of iGaming / affiliate business a company is. */
enum CompanyType: string implements HasColor, HasLabel
{
    /** Runs casinos or sportsbooks under its own brands. */
    case Operator = 'operator';

    /** Affiliate network or media company: review and comparison sites. */
    case Affiliate = 'affiliate';

    /** B2B: platforms, game studios, sportsbook tech, payments, CRM. */
    case Supplier = 'supplier';

    public function getLabel(): string
    {
        return match ($this) {
            self::Operator => 'Operator',
            self::Affiliate => 'Affiliate',
            self::Supplier => 'B2B supplier',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Operator => 'info',
            self::Affiliate => 'success',
            self::Supplier => 'gray',
        };
    }
}
