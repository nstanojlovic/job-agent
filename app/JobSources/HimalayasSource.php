<?php

namespace App\JobSources;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

/**
 * Himalayas search API (remote jobs). Every configured search runs once per
 * term: first jobs open to Serbia, then a page of jobs from anywhere. Each
 * description ends with Himalayas' own "Originally posted on Himalayas"
 * credit, and `url` links back to them.
 */
class HimalayasSource implements JobSource
{
    public function name(): string
    {
        return 'himalayas';
    }

    public function fetch(): Collection
    {
        return collect(config('jobagent.himalayas.searches'))
            ->crossJoin(config('jobagent.search_terms'))
            ->flatMap(fn (array $query) => $this->search($query[1], $query[0]['country'] ?? null, (int) ($query[0]['pages'] ?? 1)))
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
                applyBy: is_numeric($job['expiryDate'] ?? null) ? CarbonImmutable::createFromTimestamp((int) $job['expiryDate']) : null,
            ))
            ->values();
    }

    /** @return list<mixed> */
    private function search(string $term, ?string $country, int $pages): array
    {
        $jobs = [];

        foreach (range(1, max(1, $pages)) as $page) {
            $results = Http::timeout(30)
                ->withUserAgent(config('jobagent.user_agent'))
                ->get('https://himalayas.app/jobs/api/search', array_filter([
                    'q' => $term,
                    'country' => $country,
                    'sort' => 'recent',
                    'page' => $page,
                ]))
                ->throw()
                ->json('jobs', []);

            if ($results === []) {
                break;
            }

            array_push($jobs, ...array_values($results));
        }

        return $jobs;
    }

    private function location(array $job): string
    {
        $countries = collect($job['locationRestrictions'] ?? [])
            ->map(fn ($country) => is_array($country) ? ($country['name'] ?? null) : $country)
            ->filter()
            ->values();

        if ($countries->isEmpty()) {
            return 'Remote (worldwide)';
        }

        // These lists can name 60 countries. Put Serbia first so it survives the column limit.
        if ($countries->contains('Serbia') && $countries->count() > 1) {
            return 'Remote: Serbia and '.($countries->count() - 1).' more';
        }

        return 'Remote: '.$countries->implode(', ');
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
