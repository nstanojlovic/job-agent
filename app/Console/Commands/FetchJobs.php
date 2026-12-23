<?php

namespace App\Console\Commands;

use App\Enums\JobStatus;
use App\JobSources\CompanyBoardsSource;
use App\JobSources\DouSource;
use App\JobSources\HimalayasSource;
use App\JobSources\JobData;
use App\JobSources\JobicySource;
use App\JobSources\JobSource;
use App\JobSources\JustJoinItSource;
use App\JobSources\LaraJobsSource;
use App\JobSources\RemoteOkSource;
use App\JobSources\RemotiveSource;
use App\JobSources\RssSource;
use App\JobSources\WebSearchSource;
use App\Models\JobListing;
use App\Services\JobScreener;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Throwable;

class FetchJobs extends Command
{
    protected $signature = 'jobs:fetch
        {--no-ai : Only collect jobs, skip Claude screening}
        {--limit=200 : Max number of jobs to screen in one run}';

    protected $description = 'Collect new WordPress/PHP jobs from all sources and screen them with Claude';

    public function handle(JobScreener $screener): int
    {
        $new = 0;
        $blocked = $this->blockedCompanyKeys();

        foreach ($this->sources() as $source) {
            try {
                $jobs = $source->fetch()->filter(fn (JobData $job) => $this->isRelevant($job));
            } catch (Throwable $e) {
                // One broken feed shouldn't stop the others.
                $this->warn("{$source->name()}: failed ({$e->getMessage()})");
                report($e);

                continue;
            }

            $added = 0;
            $skipped = 0;

            foreach ($jobs as $job) {
                if ($this->shouldSkip($job, $blocked)) {
                    $skipped++;

                    continue;
                }

                $listing = JobListing::firstOrCreate(
                    ['source' => $job->source, 'external_id' => $job->externalId],
                    $job->toAttributes(),
                );

                $added += $listing->wasRecentlyCreated ? 1 : 0;
            }

            $new += $added;
            $this->info("{$source->name()}: {$jobs->count()} relevant, {$added} new, {$skipped} already tracked or blocked");
        }

        $this->info("Total new jobs: {$new}");

        if ($this->option('no-ai')) {
            return self::SUCCESS;
        }

        $this->screen($screener);

        return self::SUCCESS;
    }

    private function screen(JobScreener $screener): void
    {
        $pending = JobListing::unscored()->latest('posted_at')->limit((int) $this->option('limit'))->get();

        if ($pending->isEmpty()) {
            $this->info('Nothing to screen.');

            return;
        }

        $this->info("Screening {$pending->count()} jobs with Claude…");

        $matches = 0;

        $this->withProgressBar($pending, function (JobListing $job) use ($screener, &$matches) {
            try {
                $screened = $screener->screen($job);
                $matches += $screened->ai_score > 0 ? 1 : 0;
            } catch (Throwable $e) {
                // Left unscored, so the next run tries again.
                report($e);
            }
        });

        $this->newLine();
        $this->info("Matches: {$matches}");
    }

    /** @return list<JobSource> */
    private function sources(): array
    {
        $feeds = config('jobagent.feeds');

        $sources = [
            new RemotiveSource,
            new RemoteOkSource,
            // Titles look like "Company Name: Job Title".
            new RssSource('weworkremotely', $feeds['weworkremotely'], '/^(?<company>.+?): (?<title>.+)$/u'),
            new RssSource('wordpress-jobs', $feeds['wordpress-jobs']),
            // Titles look like "Job Title at Company Name"; the board only lists work-from-anywhere jobs.
            new RssSource('realworkfromanywhere', $feeds['realworkfromanywhere'], '/^(?<title>.+) at (?<company>.+)$/u', 'Remote (worldwide)'),
            new JustJoinItSource,
            new LaraJobsSource,
            new HimalayasSource,
            new JobicySource,
            new DouSource,
            new CompanyBoardsSource,
        ];

        // Costs API credit, so it's opt-in. Runs last: whatever the boards already found is skipped.
        if (config('jobagent.web_search.enabled')) {
            $sources[] = app(WebSearchSource::class);
        }

        return $sources;
    }

    /**
     * Company keys to drop outright: known agencies from config, plus every company
     * that rejected me. Skipping a role only drops that role (see shouldSkip), so a
     * company's next WordPress opening still comes through.
     *
     * @return array<string, true>
     */
    private function blockedCompanyKeys(): array
    {
        return collect(config('jobagent.blocked_companies', []))
            ->merge(JobListing::where('status', JobStatus::Rejected)->pluck('company'))
            ->map(fn (?string $company) => JobListing::companyKey($company))
            ->filter()
            ->mapWithKeys(fn (string $key) => [$key => true])
            ->all();
    }

    /**
     * Skip jobs that are already tracked (same link, or same company + role, whatever
     * the status or source) and jobs from blocked companies.
     *
     * @param  array<string, true>  $blocked
     */
    private function shouldSkip(JobData $job, array $blocked): bool
    {
        $companyKey = JobListing::companyKey($job->company);

        if ($companyKey !== null && isset($blocked[$companyKey])) {
            return true;
        }

        $dedupeKey = JobListing::dedupeKey($job->company, $job->title);

        return JobListing::query()
            ->where(function ($query) use ($job, $dedupeKey) {
                $query->where('url', $job->url);

                if ($dedupeKey !== null) {
                    $query->orWhere('dedupe_key', $dedupeKey);
                }
            })
            ->exists();
    }

    /** Cheap keyword + age filter, so Claude only sees plausible jobs. */
    private function isRelevant(JobData $job): bool
    {
        // A posting still on a company's own careers page is still open, however old.
        if ($job->source === 'company-boards') {
            return $this->isRelevantCompanyJob($job);
        }

        // Claude picked these against my profile already.
        if ($job->source === 'web-search') {
            return true;
        }

        if ($job->postedAt && $job->postedAt->lt(now()->subDays(config('jobagent.max_age_days')))) {
            return false;
        }

        // jobs.wordpress.net and LaraJobs only list WordPress / Laravel jobs.
        if (in_array($job->source, ['wordpress-jobs', 'larajobs'], true)) {
            return true;
        }

        $haystack = Str::lower($job->title.' '.implode(' ', $job->tags).' ');

        return Str::contains($haystack, config('jobagent.keywords'))
            || Str::contains(Str::lower((string) $job->description), config('jobagent.description_keywords'));
    }

    /**
     * Career boards list every department, so the title has to look right. A generic
     * title ("Backend Developer") also needs PHP or WordPress in the description, when
     * the board gives us one, which keeps .NET and Java roles away from Claude.
     */
    private function isRelevantCompanyJob(JobData $job): bool
    {
        $title = Str::lower($job->title).' ';

        if (Str::contains($title, [...config('jobagent.keywords'), ...config('jobagent.company_boards.title_keywords')])) {
            return true;
        }

        return Str::contains($title, config('jobagent.company_boards.generic_title_keywords'))
            && (blank($job->description)
                || Str::contains(Str::lower($job->description), ['php', ...config('jobagent.description_keywords')]));
    }
}
