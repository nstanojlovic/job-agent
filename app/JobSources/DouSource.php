<?php

namespace App\JobSources;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * DOU, the Ukrainian IT job board (RSS). Some product companies there hire
 * remotely in English. Titles look like "Role в Company, $3000, Київ, віддалено",
 * where "віддалено" means remote; anything without it is dropped.
 */
class DouSource implements JobSource
{
    public function name(): string
    {
        return 'dou';
    }

    public function fetch(): Collection
    {
        return (new RssSource($this->name(), config('jobagent.feeds.dou')))
            ->fetch()
            ->map(fn (JobData $job) => $this->parse($job))
            ->filter()
            ->unique('externalId')
            ->values();
    }

    private function parse(JobData $job): ?JobData
    {
        $heading = str_replace("\u{A0}", ' ', html_entity_decode($job->title, ENT_QUOTES | ENT_HTML5));

        if (! preg_match('/^(?<title>.+) в (?<company>[^,]+)(?<details>,.*)?$/u', $heading, $match)
            || ! Str::contains($match['details'] ?? '', 'віддалено')) {
            return null;
        }

        // The guid changes whenever a posting is bumped, the link doesn't.
        $url = Str::before($job->url, '?');
        preg_match('/(?:до |від )?\$[\d–-]+/u', $match['details'], $pay);

        return new JobData(
            source: $this->name(),
            externalId: $url,
            url: $url,
            title: trim($match['title']),
            company: trim($match['company']),
            location: 'Remote (listed in Ukraine)',
            salary: $pay ? strtr($pay[0], ['до ' => 'up to ', 'від ' => 'from ']).' / month' : null,
            tags: ['PHP'],
            description: $job->description,
            postedAt: $job->postedAt,
        );
    }
}
