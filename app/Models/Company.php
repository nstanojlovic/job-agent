<?php

namespace App\Models;

use App\Enums\CareersBoard;
use App\Enums\CompanyType;
use App\Enums\OutreachStatus;
use App\Enums\RemotePolicy;
use Database\Factories\CompanyFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** An iGaming, affiliate or WordPress / PHP company I may approach directly. Private: never shown publicly. */
class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use HasFactory;

    protected $guarded = [];

    /** Days after the first email before a follow-up is due. */
    public const FOLLOW_UP_AFTER_DAYS = 10;

    protected function casts(): array
    {
        return [
            'type' => CompanyType::class,
            'remote_policy' => RemotePolicy::class,
            'careers_board' => CareersBoard::class,
            'outreach_status' => OutreachStatus::class,
            'board_checked_at' => 'datetime',
            'contacted_on' => 'date',
            'follow_up_on' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Company $company) {
            if ($company->isDirty('outreach_status') && $company->outreach_status === OutreachStatus::Emailed) {
                $company->contacted_on ??= today();
                $company->follow_up_on ??= $company->contacted_on->copy()->addDays(self::FOLLOW_UP_AFTER_DAYS);
            }

            // No reminders once they've answered or I've given up.
            if ($company->isDirty('outreach_status') && ! in_array($company->outreach_status, OutreachStatus::waiting(), true)) {
                $company->follow_up_on = null;
            }
        });
    }

    /** Companies whose job feed jobs:fetch should read. */
    public function scopeWithCareersBoard(Builder $query): Builder
    {
        return $query->whereNotNull('careers_board')->whereNotNull('careers_board_slug');
    }

    /** Emailed, no answer, and the follow-up date has come. */
    public function scopeFollowUpDue(Builder $query): Builder
    {
        return $query
            ->whereIn('outreach_status', OutreachStatus::waiting())
            ->whereDate('follow_up_on', '<=', today());
    }

    /** A mailto: link that opens the drafted email in my own mail app. */
    public function mailtoUrl(): ?string
    {
        if (blank($this->contact_email)) {
            return null;
        }

        return 'mailto:'.$this->contact_email.'?'.http_build_query([
            'subject' => (string) $this->outreach_subject,
            'body' => (string) $this->outreach_email,
        ], '', '&', PHP_QUERY_RFC3986);
    }
}
