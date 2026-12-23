<?php

namespace App\JobSources;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use SimpleXMLElement;
use Throwable;

/**
 * Generic RSS source, used for We Work Remotely, jobs.wordpress.net and
 * Real Work From Anywhere. Each configured feed URL is read and its <item>s
 * become jobs. One broken feed doesn't stop the source's other feeds.
 */
class RssSource implements JobSource
{
    /**
     * @param  list<string>  $feeds
     * @param  ?string  $titlePattern  Regex with `title` and `company` groups, for feeds that put both in <title>.
     * @param  ?string  $defaultLocation  Used when the feed has no <region>.
     */
    public function __construct(
        private readonly string $name,
        private readonly array $feeds,
        private readonly ?string $titlePattern = null,
        private readonly ?string $defaultLocation = null,
    ) {}

    public function name(): string
    {
        return $this->name;
    }

    public function fetch(): Collection
    {
        $failures = [];

        $jobs = collect($this->feeds)->flatMap(function (string $feed) use (&$failures) {
            try {
                return $this->items($feed);
            } catch (Throwable $e) {
                $failures[] = $e;

                return [];
            }
        });

        if ($failures !== [] && count($failures) === count($this->feeds)) {
            throw $failures[0];
        }

        array_walk($failures, fn (Throwable $e) => report($e));

        return $jobs
            ->unique(fn (JobData $job) => $job->externalId)
            ->values();
    }

    /** @return list<JobData> */
    private function items(string $feed): array
    {
        $body = Http::timeout(30)
            ->withUserAgent(config('jobagent.user_agent'))
            ->get($feed)
            ->throw()
            ->body();

        $xml = @simplexml_load_string($body, SimpleXMLElement::class, LIBXML_NOCDATA);

        if ($xml === false) {
            throw new RuntimeException("Could not parse RSS feed: {$feed}");
        }

        $jobs = [];

        foreach ($xml->channel->item as $item) {
            $link = trim((string) $item->link);
            $title = trim((string) $item->title);
            $company = null;

            if ($this->titlePattern !== null && preg_match($this->titlePattern, $title, $match)) {
                [$company, $title] = [trim($match['company']), trim($match['title'])];
            }

            $tags = [];
            foreach ($item->category as $category) {
                if (trim((string) $category) !== '') {
                    $tags[] = trim((string) $category);
                }
            }

            $guid = trim((string) $item->guid);
            $pubDate = trim((string) $item->pubDate);

            $jobs[] = new JobData(
                source: $this->name,
                externalId: $guid !== '' ? $guid : $link,
                url: $link,
                title: $title,
                company: $company,
                location: trim((string) $item->region) ?: $this->defaultLocation,
                tags: $tags,
                description: (string) $item->description,
                postedAt: $pubDate !== '' ? CarbonImmutable::parse($pubDate) : null,
            );
        }

        return $jobs;
    }
}
