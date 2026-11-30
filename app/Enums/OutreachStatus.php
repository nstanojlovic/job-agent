<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Where I am with a speculative application to one company. */
enum OutreachStatus: string implements HasColor, HasLabel
{
    case NotContacted = 'not_contacted';
    case Emailed = 'emailed';
    case FollowedUp = 'followed_up';
    case Replied = 'replied';
    case Interview = 'interview';
    case NotNow = 'not_now';
    case Skipped = 'skipped';

    public function getLabel(): string
    {
        return match ($this) {
            self::NotContacted => 'Not contacted',
            self::FollowedUp => 'Followed up',
            self::NotNow => 'Not hiring now',
            default => ucfirst($this->value),
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::NotContacted => 'info',
            self::Emailed, self::FollowedUp => 'primary',
            self::Replied, self::Interview => 'success',
            self::NotNow => 'warning',
            self::Skipped => 'gray',
        };
    }

    /**
     * Sent and waiting to hear back.
     *
     * @return list<self>
     */
    public static function waiting(): array
    {
        return [self::Emailed, self::FollowedUp];
    }
}
