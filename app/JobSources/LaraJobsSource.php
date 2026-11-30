<?php

namespace App\JobSources;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use SimpleXMLElement;

/**
 * LaraJobs RSS feed (Laravel-only board). Job details live in the `job:`
 * namespace; the description is always empty, so Claude screens on the
 * title, tags and location.
 */
class LaraJobsSource implements JobSource
{
    private const FEED = 'https://larajobs.com/feed';

    private const NAMESPACE = 'https://larajobs.com';

    public function name(): string
    {
        return 'larajobs';
    }

    public function fetch(): Collection
    {
        $body = Http::timeout(30)
            ->withUserAgent(config('jobagent.user_agent'))
            ->get(self::FEED)
            ->throw()
            ->body();

        $xml = @simplexml_load_string($body, SimpleXMLElement::class, LIBXML_NOCDATA);

        if ($xml === false) {
            throw new RuntimeException('Could not parse the LaraJobs feed');
        }

        $jobs = [];

        foreach ($xml->channel->item as $item) {
            $job = $item->children(self::NAMESPACE);
            $link = trim((string) $item->link);
            $guid = trim((string) $item->guid);
            $pubDate = trim((string) $item->pubDate);
            $location = trim((string) $job->location);
            $jobType = trim((string) $job->job_type);

            $jobs[] = new JobData(
                source: $this->name(),
                externalId: $guid !== '' ? $guid : $link,
                url: $link,
                title: trim((string) $item->title),
                company: $this->text($job->company),
                location: $location !== '' ? $location : null,
                salary: $this->text($job->salary),
                tags: array_values(array_filter(array_map('trim', explode(',', (string) $job->tags)))),
                description: $jobType !== '' ? '<p>Job type: '.e(str_replace('_', ' ', strtolower($jobType))).'</p>' : null,
                postedAt: $pubDate !== '' ? CarbonImmutable::parse($pubDate) : null,
            );
        }

        return collect($jobs);
    }

    /** Feed values are HTML-escaped inside CDATA ("Feast &amp; Fettle"). */
    private function text(SimpleXMLElement $element): ?string
    {
        $value = trim(html_entity_decode((string) $element, ENT_QUOTES | ENT_HTML5));

        return $value !== '' ? $value : null;
    }
}
