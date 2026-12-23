<?php

namespace App\Enums;

/**
 * Where a remote job says it hires, read from its free-text location. A label
 * and a filter only: I apply to other countries' listings too, so nothing is
 * ever rejected because of this.
 */
enum JobRegion: string
{
    case Serbia = 'serbia';
    case Worldwide = 'worldwide';
    case Europe = 'europe';
    case Elsewhere = 'elsewhere';
    case Unknown = 'unknown';

    public static function fromLocation(?string $location): self
    {
        $location = mb_strtolower(trim((string) $location));

        return match (true) {
            (bool) preg_match('/serbia|srbija|belgrade|beograd|novi sad|\bni[sš]\b/u', $location) => self::Serbia,
            (bool) preg_match('/worldwide|anywhere|\bglobal/u', $location) => self::Worldwide,
            (bool) preg_match('/\beurope(?!an union)|\bemea\b|\bcee\b|balkan|\bces?t\b|\beet\b|(?:utc|gmt) ?(?:\+|±|\+\/-) ?[0-3]\b/u', $location) => self::Europe,
            // Just "Remote", or a board's own note about an office, says nothing about countries.
            in_array(trim((string) preg_replace('/\(office:.*?\)|fully|100%|[():,-]/u', '', $location)), ['', 'remote'], true) => self::Unknown,
            default => self::Elsewhere,
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Serbia => 'Names Serbia',
            self::Worldwide => 'Worldwide',
            self::Europe => 'Europe',
            self::Elsewhere => 'Another country',
            self::Unknown => 'Not specified',
        };
    }

    public function isOpenToSerbia(): bool
    {
        return in_array($this, [self::Serbia, self::Worldwide, self::Europe], true);
    }
}
