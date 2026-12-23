<?php

namespace App\JobSources;

use App\Enums\CareersBoard;
use App\Models\Company;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use SimpleXMLElement;
use Throwable;

/**
 * Reads the public job feeds of the companies in the Companies section
 * (Greenhouse, Lever, Workable, SmartRecruiters, Ashby, Recruitee, Personio,
 * Teamtailor, Rippling).
 *
 * Every company is checked on its own: a wrong slug or a feed that's down
 * is saved on that company as `board_error` and the others carry on. The
 * total number of postings (any department) is saved as `board_open_jobs`,
 * so the Companies list shows who's hiring and who to email instead.
 */
class CompanyBoardsSource implements JobSource
{
    public function name(): string
    {
        return 'company-boards';
    }

    public function fetch(): Collection
    {
        return Company::withCareersBoard()
            ->orderBy('name')
            ->get()
            ->flatMap(fn (Company $company) => $this->check($company))
            ->values();
    }

    /** @return Collection<int, JobData> */
    public function check(Company $company): Collection
    {
        try {
            $jobs = $this->read($company)->unique('externalId')->values();
        } catch (Throwable $e) {
            // A 404 is a wrong slug, shown on the company. Anything else is worth a log entry.
            if (! $e instanceof RequestException) {
                report($e);
            }

            $company->update([
                'board_checked_at' => now(),
                'board_error' => mb_substr($this->errorMessage($e), 0, 255),
            ]);

            return collect();
        }

        $company->update([
            'board_checked_at' => now(),
            'board_open_jobs' => $jobs->count(),
            'board_error' => null,
        ]);

        return $jobs;
    }

    /** @return Collection<int, JobData> */
    private function read(Company $company): Collection
    {
        $slug = trim((string) $company->careers_board_slug);

        return match ($company->careers_board) {
            CareersBoard::Greenhouse, CareersBoard::GreenhouseEu => $this->greenhouse($company, $slug),
            CareersBoard::Lever => $this->lever($company, $slug),
            CareersBoard::Workable => $this->workable($company, $slug),
            CareersBoard::SmartRecruiters => $this->smartRecruiters($company, $slug),
            CareersBoard::Ashby => $this->ashby($company, $slug),
            CareersBoard::Recruitee => $this->recruitee($company, $slug),
            CareersBoard::Personio => $this->personio($company, $slug),
            CareersBoard::Teamtailor => $this->teamtailor($company, $slug),
            CareersBoard::Rippling => $this->rippling($company, $slug),
            default => throw new RuntimeException('No careers board set'),
        };
    }

    /** https://developers.greenhouse.io/job-board.html (EU-hosted boards use the same API host). */
    private function greenhouse(Company $company, string $slug): Collection
    {
        return collect($this->json("https://boards-api.greenhouse.io/v1/boards/{$slug}/jobs", ['content' => 'true'])['jobs'] ?? [])
            ->map(fn (array $job) => $this->job(
                company: $company,
                id: $job['id'],
                url: $job['absolute_url'],
                title: $job['title'],
                location: $job['location']['name'] ?? null,
                tags: collect($job['departments'] ?? [])->pluck('name')->all(),
                description: html_entity_decode((string) ($job['content'] ?? ''), ENT_QUOTES | ENT_HTML5),
                postedAt: $job['first_published'] ?? $job['updated_at'] ?? null,
            ));
    }

    /** https://github.com/lever/postings-api */
    private function lever(Company $company, string $slug): Collection
    {
        return collect($this->json("https://api.lever.co/v0/postings/{$slug}", ['mode' => 'json']))
            ->map(fn (array $job) => $this->job(
                company: $company,
                id: $job['id'],
                url: $job['hostedUrl'],
                title: $job['text'],
                location: ($job['workplaceType'] ?? null) === 'remote'
                    ? 'Remote'.(isset($job['categories']['location']) ? ': '.$job['categories']['location'] : '')
                    : ($job['categories']['location'] ?? null),
                tags: array_values(array_filter([$job['categories']['team'] ?? null, $job['categories']['commitment'] ?? null])),
                description: ($job['description'] ?? '').collect($job['lists'] ?? [])
                    ->map(fn (array $list) => '<h3>'.e($list['text'] ?? '').'</h3><ul>'.($list['content'] ?? '').'</ul>')
                    ->implode('').($job['additional'] ?? ''),
                postedAt: isset($job['createdAt']) ? CarbonImmutable::createFromTimestampMs($job['createdAt']) : null,
            ));
    }

    /** Workable's public careers-widget API. */
    private function workable(Company $company, string $slug): Collection
    {
        return collect($this->json("https://apply.workable.com/api/v1/widget/accounts/{$slug}", ['details' => 'true'])['jobs'] ?? [])
            ->map(fn (array $job) => $this->job(
                company: $company,
                id: $job['shortcode'],
                url: $job['url'] ?? $job['shortlink'] ?? "https://apply.workable.com/{$slug}/j/{$job['shortcode']}/",
                title: $job['title'],
                location: ($job['telecommuting'] ?? false)
                    ? 'Remote'
                    : implode(', ', array_filter([$job['city'] ?? null, $job['country'] ?? null])),
                tags: array_values(array_filter([$job['department'] ?? null, $job['employment_type'] ?? null, $job['experience'] ?? null])),
                description: $job['description'] ?? null,
                postedAt: $job['published_on'] ?? $job['created_at'] ?? null,
            ));
    }

    /** https://developers.smartrecruiters.com/docs/posting-api (list only, so no description). */
    private function smartRecruiters(Company $company, string $slug): Collection
    {
        return collect($this->json("https://api.smartrecruiters.com/v1/companies/{$slug}/postings", ['limit' => 100])['content'] ?? [])
            ->map(fn (array $job) => $this->job(
                company: $company,
                id: $job['id'],
                url: "https://jobs.smartrecruiters.com/{$slug}/{$job['id']}",
                title: $job['name'],
                location: ($job['location']['remote'] ?? false)
                    ? 'Remote'
                    : ($job['location']['fullLocation'] ?? implode(', ', array_filter([$job['location']['city'] ?? null, $job['location']['country'] ?? null]))),
                tags: array_values(array_filter([
                    $job['department']['label'] ?? null,
                    $job['typeOfEmployment']['label'] ?? null,
                    $job['experienceLevel']['label'] ?? null,
                ])),
                description: null,
                postedAt: $job['releasedDate'] ?? null,
            ));
    }

    /** https://developers.ashbyhq.com/docs/public-job-posting-api */
    private function ashby(Company $company, string $slug): Collection
    {
        return collect($this->json("https://api.ashbyhq.com/posting-api/job-board/{$slug}")['jobs'] ?? [])
            ->filter(fn (array $job) => $job['isListed'] ?? true)
            ->map(fn (array $job) => $this->job(
                company: $company,
                id: $job['id'] ?? $job['jobUrl'],
                url: $job['jobUrl'],
                title: $job['title'],
                location: ($job['isRemote'] ?? false) ? 'Remote: '.($job['location'] ?? 'anywhere') : ($job['location'] ?? null),
                tags: array_values(array_filter([$job['department'] ?? null, $job['employmentType'] ?? null])),
                description: $job['descriptionHtml'] ?? null,
                postedAt: $job['publishedAt'] ?? null,
            ));
    }

    /** Recruitee's public careers-site API. */
    private function recruitee(Company $company, string $slug): Collection
    {
        return collect($this->json("https://{$slug}.recruitee.com/api/offers/")['offers'] ?? [])
            ->map(fn (array $job) => $this->job(
                company: $company,
                id: $job['id'],
                url: $job['careers_url'],
                title: $job['title'],
                location: ($job['remote'] ?? false) ? 'Remote' : ($job['location'] ?? null),
                tags: array_values(array_filter([$job['department'] ?? null, $job['employment_type_code'] ?? null])),
                description: ($job['description'] ?? '').($job['requirements'] ?? ''),
                postedAt: $job['published_at'] ?? $job['created_at'] ?? null,
            ));
    }

    /** Personio's XML feed. The slug is "acme" (for acme.jobs.personio.de) or a full host. */
    private function personio(Company $company, string $slug): Collection
    {
        $host = Str::contains($slug, '.') ? $slug : "{$slug}.jobs.personio.de";

        $xml = new SimpleXMLElement(Http::timeout(30)
            ->withUserAgent(config('jobagent.user_agent'))
            ->get("https://{$host}/xml", ['language' => 'en'])
            ->throw()
            ->body(), LIBXML_NOCDATA);

        return collect($xml->xpath('//position') ?: [])
            ->map(fn (SimpleXMLElement $job) => $this->job(
                company: $company,
                id: (string) $job->id,
                url: "https://{$host}/job/{$job->id}",
                title: (string) $job->name,
                location: (string) $job->office ?: null,
                tags: array_values(array_filter([(string) $job->department, (string) $job->employmentType, (string) $job->seniority])),
                description: collect($job->xpath('jobDescriptions/jobDescription') ?: [])
                    ->map(fn (SimpleXMLElement $part) => '<h3>'.e((string) $part->name).'</h3>'.$part->value)
                    ->implode(''),
                postedAt: (string) $job->createdAt ?: null,
            ));
    }

    /** Every Teamtailor careers site has an RSS feed. Locations live in the `tt:` namespace. */
    private function teamtailor(Company $company, string $slug): Collection
    {
        $xml = new SimpleXMLElement(Http::timeout(30)
            ->withUserAgent(config('jobagent.user_agent'))
            ->get("https://{$slug}.teamtailor.com/jobs.rss")
            ->throw()
            ->body(), LIBXML_NOCDATA);

        return collect($xml->xpath('//item') ?: [])
            ->map(function (SimpleXMLElement $job) use ($company) {
                $details = $job->children('https://teamtailor.com/locations');
                $places = collect($details->locations->location ?? [])
                    ->map(fn (SimpleXMLElement $place) => implode(', ', array_filter([(string) $place->city, (string) $place->country])))
                    ->filter()
                    ->unique()
                    ->implode(' / ');

                return $this->job(
                    company: $company,
                    id: (string) $job->guid ?: (string) $job->link,
                    url: (string) $job->link,
                    title: (string) $job->title,
                    location: (string) $job->remoteStatus === 'fully'
                        ? 'Remote'.($places !== '' ? ': '.$places : '')
                        : $places,
                    tags: array_values(array_filter([(string) $details->department, (string) $details->role])),
                    description: (string) $job->description,
                    postedAt: (string) $job->pubDate ?: null,
                );
            });
    }

    /** Rippling's careers-page API (list only, so no description). A job is repeated once per location. */
    private function rippling(Company $company, string $slug): Collection
    {
        return collect($this->json("https://ats.rippling.com/api/v2/board/{$slug}/jobs", ['page' => 0, 'pageSize' => 100])['items'] ?? [])
            ->groupBy('id')
            ->map(fn (Collection $copies, string $id) => $this->job(
                company: $company,
                id: $id,
                url: $copies->first()['url'],
                title: $copies->first()['name'],
                location: $copies->pluck('locations')->flatten(1)->pluck('name')->filter()->map(fn (string $name) => trim($name))->unique()->implode(' / '),
                tags: array_values(array_filter([$copies->first()['department']['name'] ?? null])),
                description: null,
                postedAt: null,
            ))
            ->values();
    }

    /** @param  array<string, mixed>  $query */
    private function json(string $url, array $query = []): array
    {
        $data = Http::timeout(30)
            ->withUserAgent(config('jobagent.user_agent'))
            ->acceptJson()
            ->get($url, $query)
            ->throw()
            ->json();

        if (! is_array($data)) {
            throw new RuntimeException('Unexpected response (not JSON)');
        }

        return $data;
    }

    /** @param  list<string>  $tags */
    private function job(
        Company $company,
        string|int $id,
        string $url,
        string $title,
        ?string $location,
        array $tags,
        ?string $description,
        CarbonImmutable|string|null $postedAt,
    ): JobData {
        return new JobData(
            source: $this->name(),
            externalId: $company->careers_board->value.':'.$company->careers_board_slug.':'.$id,
            url: $url,
            title: trim($title),
            company: $company->name,
            location: filled($location) ? $location : null,
            tags: $tags,
            description: filled($description) ? $description : null,
            postedAt: match (true) {
                $postedAt instanceof CarbonImmutable => $postedAt,
                blank($postedAt) => null,
                default => rescue(fn () => CarbonImmutable::parse($postedAt), null, report: false),
            },
        );
    }

    private function errorMessage(Throwable $e): string
    {
        if ($e instanceof RequestException) {
            return match ($e->response->status()) {
                404 => 'Board not found (404): check the slug',
                default => 'Board returned HTTP '.$e->response->status(),
            };
        }

        return $e->getMessage();
    }
}
