<?php

use App\JobSources\HimalayasSource;
use App\JobSources\JobicySource;
use App\JobSources\LaraJobsSource;
use Illuminate\Support\Facades\Http;

it('reads LaraJobs items including the job: namespace fields', function () {
    Http::fake(['larajobs.com/*' => Http::response(<<<'XML'
        <?xml version="1.0" encoding="UTF-8"?>
        <rss version="2.0" xmlns:job="https://larajobs.com">
          <channel>
            <item>
              <title>Senior Laravel Developer</title>
              <link>https://larajobs.com/job/3958</link>
              <pubDate>Wed, 25 Nov 2026 18:32:27 +0000</pubDate>
              <job:location><![CDATA[Remote]]></job:location>
              <job:job_type><![CDATA[FULL_TIME]]></job:job_type>
              <job:salary><![CDATA[$150,000]]></job:salary>
              <job:company><![CDATA[Feast &amp; Fettle]]></job:company>
              <job:tags><![CDATA[Fullstack,Laravel,VueJS]]></job:tags>
              <guid isPermaLink="false">https://larajobs.com/job/3958</guid>
              <description><![CDATA[ ]]></description>
            </item>
          </channel>
        </rss>
        XML)]);

    $job = (new LaraJobsSource)->fetch()->sole();

    expect($job->source)->toBe('larajobs')
        ->and($job->externalId)->toBe('https://larajobs.com/job/3958')
        ->and($job->company)->toBe('Feast & Fettle')
        ->and($job->location)->toBe('Remote')
        ->and($job->salary)->toBe('$150,000')
        ->and($job->tags)->toBe(['Fullstack', 'Laravel', 'VueJS'])
        ->and($job->description)->toBe('<p>Job type: full time</p>')
        ->and($job->postedAt->toDateString())->toBe('2026-11-25');
});

it('searches Himalayas per term and page and drops duplicates', function () {
    config(['jobagent.search_terms' => ['wordpress', 'php'], 'jobagent.himalayas.pages' => 2]);

    $job = [
        'guid' => 'https://himalayas.app/companies/acme/jobs/wordpress-developer',
        'title' => 'WordPress Developer',
        'companyName' => 'Acme',
        'locationRestrictions' => ['United States'],
        'categories' => ['WordPress-Developer'],
        'seniority' => ['Mid-level'],
        'pubDate' => now()->subDay()->timestamp,
        'description' => '<p>Build sites</p>',
        'minSalary' => 60000, 'maxSalary' => 80000, 'currency' => 'USD', 'salaryPeriod' => 'annual',
    ];

    Http::fake(['himalayas.app/*' => Http::response(['jobs' => [$job]])]);

    $jobs = (new HimalayasSource)->fetch();

    Http::assertSentCount(4);
    expect($jobs)->toHaveCount(1)
        ->and($jobs->first()->location)->toBe('Remote: United States')
        ->and($jobs->first()->salary)->toBe('60,000–80,000 USD / annual')
        ->and($jobs->first()->tags)->toBe(['WordPress-Developer', 'Mid-level']);
});

it('asks Jobicy for all search terms in one request', function () {
    config(['jobagent.search_terms' => ['wordpress', 'laravel']]);

    Http::fake(['jobicy.com/*' => Http::response(['jobs' => [[
        'id' => 123,
        'url' => 'https://jobicy.com/jobs/123-wordpress-developer',
        'jobTitle' => 'WordPress &amp; WooCommerce Developer',
        'companyName' => 'Kinsta',
        'jobIndustry' => ['Engineering'],
        'jobType' => ['full-time'],
        'jobGeo' => 'Europe',
        'jobLevel' => 'Senior',
        'jobDescription' => '<p>WordPress role</p>',
        'pubDate' => '2026-11-29T21:54:24+00:00',
        'salaryMin' => null, 'salaryMax' => null,
    ]]])]);

    $job = (new JobicySource)->fetch()->sole();

    Http::assertSent(fn ($request) => $request['tag'] === 'wordpress,laravel' && (int) $request['count'] === 100);
    expect($job->externalId)->toBe('123')
        ->and($job->title)->toBe('WordPress & WooCommerce Developer')
        ->and($job->location)->toBe('Remote: Europe')
        ->and($job->salary)->toBeNull()
        ->and($job->tags)->toBe(['Engineering', 'full-time', 'Senior']);
});
