<?php

use App\JobSources\JobData;
use App\JobSources\JustJoinItSource;
use App\Models\JobListing;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config(['jobagent.justjoinit' => ['listings' => ['https://justjoin.it/job-offers/remote/php'], 'delay_ms' => 0]]);
});

/** Wraps a flight payload the way Next.js does: split across several push() scripts. */
function nextPage(string $payload): string
{
    $scripts = collect(mb_str_split($payload, 120))
        ->map(fn (string $chunk) => '<script>self.__next_f.push('.json_encode([1, $chunk]).')</script>')
        ->implode('');

    return "<html><body>{$scripts}</body></html>";
}

function justJoinOffer(array $overrides = []): array
{
    return array_merge([
        'guid' => 'guid-1',
        'slug' => 'acme-wordpress-developer-warszawa-php',
        'title' => 'WordPress Developer',
        'companyName' => 'Acme',
        'city' => 'Warszawa',
        'workplaceType' => 'remote',
        'requiredSkills' => ['WordPress', 'PHP'],
        'niceToHaveSkills' => ['React'],
        'publishedAt' => now()->subDay()->toIso8601String(),
        'employmentTypes' => [
            ['from' => 17.84, 'to' => 21.66, 'currency' => 'usd', 'currencySource' => 'conversion', 'type' => 'b2b', 'unit' => 'hour'],
            ['from' => 15000, 'to' => 18000, 'currency' => 'pln', 'currencySource' => 'original', 'type' => 'b2b', 'unit' => 'month'],
        ],
    ], $overrides);
}

function listingPage(array $offers): string
{
    return nextPage('1:"$Sreact.fragment"'."\n".'5:["$","$L9",null,{"offers":'.json_encode($offers).'}]'."\n");
}

function offerPage(array $offer, string $body): string
{
    $offer['body'] = '$b2';
    $hex = dechex(strlen($body));

    return nextPage('2d:[null,["$","$Lb1",null,{"offer":'.json_encode($offer).'}]]'."\nb2:T{$hex},{$body}b3:T5,Other");
}

it('reads remote offers from the listing and details from the offer page', function () {
    $offer = justJoinOffer();
    $body = '<p>Wymagany język polski — zażółć gęślą jaźń</p>';

    Http::fake([
        'justjoin.it/job-offers/*' => Http::response(listingPage([
            $offer,
            justJoinOffer(['guid' => 'guid-2', 'slug' => 'office-job', 'workplaceType' => 'office']),
            justJoinOffer(['guid' => 'guid-3', 'slug' => 'old-job', 'publishedAt' => now()->subDays(60)->toIso8601String()]),
        ])),
        'justjoin.it/job-offer/acme-wordpress-developer-warszawa-php' => Http::response(offerPage(
            [
                ...$offer,
                'countryCode' => 'PL',
                'languages' => [['code' => 'pl', 'level' => 'c1']],
                'expiredAt' => '2027-01-14T22:59:59.999999Z',
                // Offer pages have objects where the listing has plain names.
                'requiredSkills' => [['id' => 'WordPress', 'name' => 'WordPress', 'level' => 4], ['id' => 'PHP', 'name' => 'PHP', 'level' => 3]],
                'niceToHaveSkills' => [['id' => 'React', 'name' => 'React', 'level' => 2]],
            ],
            $body,
        )),
    ]);

    $jobs = (new JustJoinItSource)->fetch();

    expect($jobs)->toHaveCount(1);

    /** @var JobData $job */
    $job = $jobs->first();

    expect($job->externalId)->toBe('guid-1')
        ->and($job->url)->toBe('https://justjoin.it/job-offer/acme-wordpress-developer-warszawa-php')
        ->and($job->company)->toBe('Acme')
        ->and($job->location)->toBe('Remote (office: Warszawa, PL)')
        ->and($job->salary)->toBe('15,000–18,000 PLN / month (b2b)')
        ->and($job->tags)->toBe(['WordPress', 'PHP', 'React'])
        ->and($job->applyBy->toDateString())->toBe('2027-01-14')
        ->and($job->description)->toBe('<p>Required languages (justjoin.it): pl c1</p>'.$body);
});

it('does not open offer pages for offers it already stored', function () {
    JobListing::create([
        'source' => 'justjoinit', 'external_id' => 'guid-1',
        'url' => 'https://justjoin.it/job-offer/acme-wordpress-developer-warszawa-php',
        'title' => 'WordPress Developer', 'company' => 'Acme',
    ]);

    Http::fake([
        'justjoin.it/job-offers/*' => Http::response(listingPage([justJoinOffer()])),
    ]);

    $jobs = (new JustJoinItSource)->fetch();

    expect($jobs)->toHaveCount(1);
    Http::assertSentCount(1);
});
