<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Applicant tracking systems with a public job feed that the
 * company-boards source can read. The slug is the company's id in that
 * system, e.g. "acme" in https://job-boards.greenhouse.io/acme.
 */
enum CareersBoard: string implements HasLabel
{
    case Greenhouse = 'greenhouse';
    case GreenhouseEu = 'greenhouse_eu';
    case Lever = 'lever';
    case Workable = 'workable';
    case SmartRecruiters = 'smartrecruiters';
    case Ashby = 'ashby';
    case Recruitee = 'recruitee';
    case Personio = 'personio';
    case Teamtailor = 'teamtailor';
    case Rippling = 'rippling';

    public function getLabel(): string
    {
        return match ($this) {
            self::GreenhouseEu => 'Greenhouse (EU)',
            self::SmartRecruiters => 'SmartRecruiters',
            default => ucfirst($this->value),
        };
    }

    /** Where to find the slug, shown as a hint in the company form. */
    public function slugHint(): string
    {
        return match ($this) {
            self::Greenhouse => 'job-boards.greenhouse.io/{slug}',
            self::GreenhouseEu => 'job-boards.eu.greenhouse.io/{slug}',
            self::Lever => 'jobs.lever.co/{slug}',
            self::Workable => 'apply.workable.com/{slug}',
            self::SmartRecruiters => 'jobs.smartrecruiters.com/{slug}',
            self::Ashby => 'jobs.ashbyhq.com/{slug}',
            self::Recruitee => '{slug}.recruitee.com',
            self::Personio => '{slug}.jobs.personio.de (or .com)',
            self::Teamtailor => '{slug}.teamtailor.com',
            self::Rippling => 'ats.rippling.com/{slug}/jobs',
        };
    }
}
