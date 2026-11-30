<?php

namespace App\JobSources;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

/**
 * Himalayas search API (remote jobs). Searched once per configured term,
 * a couple of pages each. Each description ends with Himalayas' own
 * "Originally posted on Himalayas" credit, and `url` links back to them.
 */
class HimalayasSource implements JobSource
{
    public function name(): string
    {
        return 'himalayas';
    }

    public function fetch(): Collection
    {
        $pages = (int) config('jobagent.himalayas.pages', 2);

        return collect(config('jobagent.search_terms'))
            ->crossJoin(range(1, max(1, $pages)))
            ->flatMap(fn (array $query) => Http::timeout(30)
                ->withUserAgent(config('jobagent.user_agent'))
                ->get('https://himalayas.app/jobs/api/search', ['q' => $query[0], 'page' => $query[1]])
                ->throw()
                ->json('jobs', []))
            ->filter(fn ($job) => is_array($job) && isset($job['guid'], $job['title']))
            ->unique('guid')
            ->map(fn (array $job) => new JobData(
                source: $this->name(),
                externalId: $job['guid'],
                url: $job['guid'],
                title: $job['title'],
                company: $job['companyName'] ?? null,
                location: $this->location($job),
                salary: $this->salary($job),
                tags: array_values(array_unique([...($job['categories'] ?? []), ...($job['seniority'] ?? [])])),
                description: $job['description'] ?? null,
                postedAt: isset($job['pubDate']) ? CarbonImmutable::createFromTimestamp((int) $job['pubDate']) : null,
            ))
            ->values();
    }

    private function location(array $job): string
    {
        $countries = $job['locationRestrictions'] ?? [];

        return $countries === [] ? 'Remote (worldwide)' : 'Remote: '.implode(', ', $countries);
    }

    private function salary(array $job): ?string
    {
        if (($job['minSalary'] ?? null) === null && ($job['maxSalary'] ?? null) === null) {
            return null;
        }

        return sprintf(
            '%s–%s %s / %s',
            number_format((float) ($job['minSalary'] ?? $job['maxSalary'])),
            number_format((float) ($job['maxSalary'] ?? $job['minSalary'])),
            $job['currency'] ?? 'USD',
            $job['salaryPeriod'] ?? 'year',
        );
    }
}
