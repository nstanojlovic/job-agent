<?php

namespace App\JobSources;

use App\Models\JobListing;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * justjoin.it, the big Polish IT job board. Many remote offers are in English.
 *
 * There is no public API (and robots.txt disallows /api/), so we read the public
 * listing pages, which embed every offer as JSON, then open each new offer's page
 * once for its description and required languages. Offers already stored are not
 * fetched again, so a normal day only costs a handful of requests.
 */
class JustJoinItSource implements JobSource
{
    public function name(): string
    {
        return 'justjoinit';
    }

    public function fetch(): Collection
    {
        $cutoff = now()->subDays(config('jobagent.max_age_days'));

        return collect(config('jobagent.justjoinit.listings'))
            ->flatMap(fn (string $url) => $this->listingOffers($url))
            ->unique('guid')
            ->filter(fn (array $offer) => ($offer['workplaceType'] ?? null) === 'remote')
            ->filter(fn (array $offer) => isset($offer['publishedAt']) && CarbonImmutable::parse($offer['publishedAt'])->gte($cutoff))
            ->map(fn (array $offer) => $this->toJob($offer))
            ->values();
    }

    /** @return list<array<string, mixed>> */
    private function listingOffers(string $url): array
    {
        $flight = NextFlight::fromHtml($this->get($url));

        return collect($flight->valuesOf('offers'))
            ->filter(fn ($offers) => is_array($offers) && array_is_list($offers))
            ->flatten(1)
            ->filter(fn ($offer) => is_array($offer) && isset($offer['guid'], $offer['slug'], $offer['title']))
            ->values()
            ->all();
    }

    /** @param array<string, mixed> $offer */
    private function toJob(array $offer): JobData
    {
        $details = $this->isKnown($offer['guid']) ? null : $this->details($offer['slug']);
        $offer = array_merge($offer, $details['offer'] ?? []);

        return new JobData(
            source: $this->name(),
            externalId: $offer['guid'],
            url: "https://justjoin.it/job-offer/{$offer['slug']}",
            title: $offer['title'],
            company: $offer['companyName'] ?? null,
            location: $this->location($offer),
            salary: $this->salary($offer['employmentTypes'] ?? []),
            tags: $this->skills($offer),
            description: $this->description($offer, $details['body'] ?? null),
            postedAt: CarbonImmutable::parse($offer['publishedAt']),
            applyBy: isset($offer['expiredAt']) ? CarbonImmutable::parse($offer['expiredAt']) : null,
        );
    }

    /**
     * Listing pages have skills as plain names, offer pages as objects ({id, name, level, group}).
     *
     * @param  array<string, mixed>  $offer
     * @return list<string>
     */
    private function skills(array $offer): array
    {
        return collect([...($offer['requiredSkills'] ?? []), ...($offer['niceToHaveSkills'] ?? [])])
            ->map(fn ($skill) => is_array($skill) ? ($skill['name'] ?? null) : $skill)
            ->filter(fn ($skill) => is_string($skill) && $skill !== '')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * The offer page has the full offer, including the description and languages.
     * A failure here only costs the description, so it's logged and skipped.
     *
     * @return array{offer: array<string, mixed>, body: ?string}|null
     */
    private function details(string $slug): ?array
    {
        usleep(config('jobagent.justjoinit.delay_ms', 500) * 1000);

        try {
            $flight = NextFlight::fromHtml($this->get("https://justjoin.it/job-offer/{$slug}"));
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        $offer = collect($flight->valuesOf('offer'))
            ->first(fn ($offer) => is_array($offer) && ($offer['slug'] ?? null) === $slug);

        if ($offer === null) {
            return null;
        }

        $body = is_string($offer['body'] ?? null) ? $flight->text($offer['body']) : null;
        unset($offer['body']);

        return ['offer' => $offer, 'body' => $body];
    }

    /** Lead with the languages so the screener can't miss a Polish requirement. */
    private function description(array $offer, ?string $body): ?string
    {
        $languages = collect($offer['languages'] ?? [])
            ->map(fn ($language) => is_array($language)
                ? trim(($language['code'] ?? $language['name'] ?? '').' '.($language['level'] ?? ''))
                : (string) $language)
            ->filter()
            ->implode(', ');

        $header = '<p>Required languages (justjoin.it): '.($languages !== '' ? e($languages) : 'not specified').'</p>';

        return $body !== null ? $header.$body : $header;
    }

    private function location(array $offer): string
    {
        $place = collect([$offer['city'] ?? null, $offer['countryCode'] ?? null])->filter()->implode(', ');

        return $place !== '' ? "Remote (office: {$place})" : 'Remote';
    }

    /**
     * Prefer the currency the employer actually posted; justjoin.it adds converted copies.
     *
     * @param  list<array<string, mixed>>  $types
     */
    private function salary(array $types): ?string
    {
        return collect($types)
            ->filter(fn (array $type) => ($type['currencySource'] ?? 'original') === 'original'
                && ($type['from'] ?? null) !== null)
            ->map(fn (array $type) => sprintf(
                '%s–%s %s / %s (%s)',
                $this->amount($type['from']),
                $this->amount($type['to'] ?? $type['from']),
                strtoupper((string) $type['currency']),
                $type['unit'] ?? 'month',
                str_replace('_', ' ', (string) ($type['type'] ?? '')),
            ))
            ->unique()
            ->implode('; ') ?: null;
    }

    private function amount(int|float|string $amount): string
    {
        $amount = (float) $amount;

        return number_format($amount, floor($amount) === $amount ? 0 : 2);
    }

    private function isKnown(string $guid): bool
    {
        return JobListing::where('source', $this->name())->where('external_id', $guid)->exists();
    }

    private function get(string $url): string
    {
        return Http::timeout(30)
            ->withUserAgent(config('jobagent.user_agent'))
            ->get($url)
            ->throw()
            ->body();
    }
}
