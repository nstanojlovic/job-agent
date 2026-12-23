<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** What kind of business a company is: iGaming / affiliate, or a direct WordPress / PHP employer. */
enum CompanyType: string implements HasColor, HasLabel
{
    /** Runs casinos or sportsbooks under its own brands. */
    case Operator = 'operator';

    /** Affiliate network or media company: review and comparison sites. */
    case Affiliate = 'affiliate';

    /** B2B: platforms, game studios, sportsbook tech, payments, CRM. */
    case Supplier = 'supplier';

    /** Product company outside iGaming that builds with WordPress or PHP. */
    case Product = 'product';

    /** Web agency that builds client sites with its own team. */
    case Studio = 'studio';

    public function getLabel(): string
    {
        return match ($this) {
            self::Operator => 'Operator',
            self::Affiliate => 'Affiliate',
            self::Supplier => 'B2B supplier',
            self::Product => 'Product company',
            self::Studio => 'Web agency',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Operator => 'info',
            self::Affiliate => 'success',
            self::Supplier, self::Product, self::Studio => 'gray',
        };
    }
}
