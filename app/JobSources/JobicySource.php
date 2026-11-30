<?php

namespace App\JobSources;

use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

/**
 * Jobicy public jobs API (remote jobs, last 7 days, newest first).
 * One request: commas in `tag` mean OR. Their terms ask for a credit and
 * a link back, which `url` provides, and for runs not at minute 00.
 */
class JobicySource implements JobSource
{
    public function name(): string
    {
        return 'jobicy';
    }

    public function fetch(): Collection
    {
        $jobs = Http::timeout(30)
            ->withUserAgent(config('jobagent.user_agent'))
            ->get('https://jobicy.com/api/jobs', [
                'tag' => implode(',', config('jobagent.search_terms')),
                'count' => 100,
            ])
            ->throw()
            ->json('jobs', []);

        return collect($jobs)
            ->filter(fn ($job) => is_array($job) && isset($job['id'], $job['jobTitle'], $job['url']))
            ->map(fn (array $job) => new JobData(
                source: $this->name(),
                externalId: (string) $job['id'],
                url: $job['url'],
                title: html_entity_decode($job['jobTitle'], ENT_QUOTES | ENT_HTML5),
                company: $job['companyName'] ?? null,
                location: 'Remote: '.(implode(', ', Arr::wrap($job['jobGeo'] ?? [])) ?: 'anywhere'),
                salary: $this->salary($job),
                tags: array_values(array_filter([
                    ...Arr::wrap($job['jobIndustry'] ?? []),
                    ...Arr::wrap($job['jobType'] ?? []),
                    ...Arr::wrap($job['jobLevel'] ?? []),
                ], 'is_string')),
                description: $job['jobDescription'] ?? null,
                postedAt: isset($job['pubDate']) ? CarbonImmutable::parse($job['pubDate']) : null,
            ))
            ->values();
    }

    private function salary(array $job): ?string
    {
        if (empty($job['salaryMin']) && empty($job['salaryMax'])) {
            return null;
        }

        return sprintf(
            '%s–%s %s / %s',
            number_format((float) ($job['salaryMin'] ?: $job['salaryMax'])),
            number_format((float) ($job['salaryMax'] ?: $job['salaryMin'])),
            $job['salaryCurrency'] ?? 'USD',
            $job['salaryPeriod'] ?? 'year',
        );
    }
}
