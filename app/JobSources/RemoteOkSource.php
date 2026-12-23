<?php

namespace App\JobSources;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

/**
 * RemoteOK JSON API. The main feed only has the latest ~100 postings, so the
 * configured tags are read too. The first element of each response is a legal
 * notice, not a job. They ask that you link back to the job URL, which we do.
 */
class RemoteOkSource implements JobSource
{
    public function name(): string
    {
        return 'remoteok';
    }

    public function fetch(): Collection
    {
        return collect([null, ...config('jobagent.remoteok.tags', [])])
            ->flatMap(fn (?string $tag) => Http::timeout(30)
                ->withUserAgent(config('jobagent.user_agent'))
                ->get('https://remoteok.com/api', array_filter(['tags' => $tag]))
                ->throw()
                ->json() ?? [])
            ->filter(fn ($job) => is_array($job) && isset($job['id'], $job['position']))
            ->unique('id')
            ->map(fn (array $job) => new JobData(
                source: $this->name(),
                externalId: (string) $job['id'],
                url: $job['url'] ?? "https://remoteok.com/remote-jobs/{$job['id']}",
                title: $job['position'],
                company: $job['company'] ?? null,
                location: ($job['location'] ?? '') ?: null,
                salary: $this->salary($job),
                tags: $job['tags'] ?? [],
                description: $job['description'] ?? null,
                postedAt: isset($job['date']) ? CarbonImmutable::parse($job['date']) : null,
            ))
            ->values();
    }

    private function salary(array $job): ?string
    {
        $min = (int) ($job['salary_min'] ?? 0);
        $max = (int) ($job['salary_max'] ?? 0);

        return $min || $max ? '$'.number_format($min).' – $'.number_format($max).' / year' : null;
    }
}
