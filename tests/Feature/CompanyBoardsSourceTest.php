<?php

use App\Enums\CareersBoard;
use App\JobSources\CompanyBoardsSource;
use App\Models\Company;
use App\Models\JobListing;
use Illuminate\Support\Facades\Http;

it('reads a Greenhouse board and records how many roles are open', function () {
    $company = Company::factory()->onBoard(CareersBoard::Greenhouse, 'acme')->create(['name' => 'Acme Casino']);

    Http::fake(['boards-api.greenhouse.io/v1/boards/acme/jobs*' => Http::response(['jobs' => [
        [
            'id' => 101,
            'title' => 'Senior PHP Developer',
            'absolute_url' => 'https://job-boards.greenhouse.io/acme/jobs/101',
            'location' => ['name' => 'Malta'],
            'departments' => [['name' => 'Engineering']],
            'content' => '&lt;p&gt;WordPress and PHP&lt;/p&gt;',
            'first_published' => '2026-09-01T10:00:00Z',
        ],
        [
            'id' => 102,
            'title' => 'Affiliate Manager',
            'absolute_url' => 'https://job-boards.greenhouse.io/acme/jobs/102',
            'location' => ['name' => 'Malta'],
        ],
    ]])]);

    $jobs = (new CompanyBoardsSource)->fetch();

    expect($jobs)->toHaveCount(2)
        ->and($jobs->first()->source)->toBe('company-boards')
        ->and($jobs->first()->externalId)->toBe('greenhouse:acme:101')
        ->and($jobs->first()->company)->toBe('Acme Casino')
        ->and($jobs->first()->description)->toBe('<p>WordPress and PHP</p>')
        ->and($jobs->first()->tags)->toBe(['Engineering'])
        ->and($company->fresh()->board_open_jobs)->toBe(2)
        ->and($company->fresh()->board_checked_at)->not->toBeNull()
        ->and($company->fresh()->board_error)->toBeNull();
});

it('reads Greenhouse EU, Lever, Workable, Recruitee, Ashby and SmartRecruiters boards', function () {
    Company::factory()->onBoard(CareersBoard::GreenhouseEu, 'eu-co')->create();
    Company::factory()->onBoard(CareersBoard::Lever, 'lever-co')->create();
    Company::factory()->onBoard(CareersBoard::Workable, 'workable-co')->create();
    Company::factory()->onBoard(CareersBoard::Recruitee, 'recruitee-co')->create();
    Company::factory()->onBoard(CareersBoard::Ashby, 'ashby-co')->create();
    Company::factory()->onBoard(CareersBoard::SmartRecruiters, 'sr-co')->create();

    Http::fake([
        'boards-api.greenhouse.io/v1/boards/eu-co/jobs*' => Http::response(['jobs' => [
            ['id' => 1, 'title' => 'Web Developer', 'absolute_url' => 'https://job-boards.eu.greenhouse.io/eu-co/jobs/1'],
        ]]),
        'api.lever.co/v0/postings/lever-co*' => Http::response([[
            'id' => 'abc', 'text' => 'WordPress Developer', 'hostedUrl' => 'https://jobs.lever.co/lever-co/abc',
            'workplaceType' => 'remote', 'categories' => ['location' => 'Europe', 'team' => 'Tech', 'commitment' => 'Full time'],
            'description' => '<p>Intro</p>', 'lists' => [['text' => 'You have', 'content' => '<li>PHP</li>']],
            'createdAt' => 1790000000000,
        ]]),
        'apply.workable.com/api/v1/widget/accounts/workable-co*' => Http::response(['jobs' => [
            ['shortcode' => 'XYZ', 'title' => 'Full Stack Developer', 'url' => 'https://apply.workable.com/j/XYZ', 'telecommuting' => true, 'published_on' => '2026-11-01'],
        ]]),
        'recruitee-co.recruitee.com/api/offers*' => Http::response(['offers' => [
            ['id' => 7, 'title' => 'Senior PHP / WordPress Developer', 'careers_url' => 'https://recruitee-co.recruitee.com/o/php', 'location' => 'Belgrade', 'remote' => false, 'description' => '<p>A</p>', 'requirements' => '<p>B</p>'],
        ]]),
        'api.ashbyhq.com/posting-api/job-board/ashby-co*' => Http::response(['jobs' => [
            ['id' => 'a1', 'title' => 'Laravel Engineer', 'jobUrl' => 'https://jobs.ashbyhq.com/ashby-co/a1', 'isRemote' => true, 'location' => 'EMEA', 'isListed' => true],
            ['id' => 'a2', 'title' => 'Hidden role', 'jobUrl' => 'https://jobs.ashbyhq.com/ashby-co/a2', 'isListed' => false],
        ]]),
        'api.smartrecruiters.com/v1/companies/sr-co/postings*' => Http::response(['content' => [
            ['id' => '999', 'name' => 'Backend Developer', 'location' => ['city' => 'Sliema', 'country' => 'mt', 'remote' => false], 'releasedDate' => '2026-10-10T08:00:00.000Z'],
        ]]),
    ]);

    $jobs = (new CompanyBoardsSource)->fetch()->keyBy('title');

    expect($jobs)->toHaveCount(6)
        ->and($jobs['WordPress Developer']->location)->toBe('Remote: Europe')
        ->and($jobs['WordPress Developer']->description)->toContain('<li>PHP</li>')
        ->and($jobs['WordPress Developer']->postedAt->year)->toBe(2026)
        ->and($jobs['Full Stack Developer']->location)->toBe('Remote')
        ->and($jobs['Senior PHP / WordPress Developer']->description)->toBe('<p>A</p><p>B</p>')
        ->and($jobs['Laravel Engineer']->location)->toBe('Remote: EMEA')
        ->and($jobs['Backend Developer']->url)->toBe('https://jobs.smartrecruiters.com/sr-co/999')
        ->and($jobs['Backend Developer']->location)->toBe('Sliema, mt');
});

it('reads a Personio XML feed', function () {
    Company::factory()->onBoard(CareersBoard::Personio, 'acme')->create();

    Http::fake(['acme.jobs.personio.de/xml*' => Http::response(<<<'XML'
        <?xml version="1.0" encoding="UTF-8"?>
        <workzag-jobs>
          <position>
            <id>418153</id>
            <office>Remote</office>
            <department>Tech</department>
            <name>Senior WordPress Developer</name>
            <employmentType>permanent</employmentType>
            <jobDescriptions>
              <jobDescription><name>Tasks</name><value><![CDATA[<p>Build sites</p>]]></value></jobDescription>
            </jobDescriptions>
            <createdAt>2026-11-20T10:00:00+00:00</createdAt>
          </position>
        </workzag-jobs>
        XML)]);

    $job = (new CompanyBoardsSource)->fetch()->sole();

    expect($job->url)->toBe('https://acme.jobs.personio.de/job/418153')
        ->and($job->location)->toBe('Remote')
        ->and($job->description)->toBe('<h3>Tasks</h3><p>Build sites</p>');
});

it('saves a broken board as an error on that company and carries on with the others', function () {
    $broken = Company::factory()->onBoard(CareersBoard::Lever, 'wrong-slug')->create(['board_open_jobs' => 3]);
    $working = Company::factory()->onBoard(CareersBoard::Recruitee, 'fine')->create();
    Company::factory()->create(); // no board: never requested

    Http::fake([
        'api.lever.co/*' => Http::response(['ok' => false], 404),
        'fine.recruitee.com/*' => Http::response(['offers' => []]),
    ]);

    $jobs = (new CompanyBoardsSource)->fetch();

    Http::assertSentCount(2);
    expect($jobs)->toBeEmpty()
        ->and($broken->fresh()->board_error)->toBe('Board not found (404): check the slug')
        ->and($broken->fresh()->board_open_jobs)->toBe(3)
        ->and($working->fresh()->board_open_jobs)->toBe(0)
        ->and($working->fresh()->board_error)->toBeNull();
});

it('keeps old but still open company jobs and filters them on the job title', function () {
    Company::factory()->onBoard(CareersBoard::Greenhouse, 'acme')->create(['name' => 'Acme Casino']);

    Http::fake([
        'boards-api.greenhouse.io/*' => Http::response(['jobs' => [
            ['id' => 1, 'title' => 'Web Developer', 'absolute_url' => 'https://gh.test/1', 'first_published' => now()->subMonths(4)->toIso8601String()],
            ['id' => 3, 'title' => 'Senior Backend Developer', 'absolute_url' => 'https://gh.test/3', 'content' => 'C# and .NET'],
            ['id' => 4, 'title' => 'Backend Developer', 'absolute_url' => 'https://gh.test/4', 'content' => 'PHP 8 and MySQL'],
            ['id' => 2, 'title' => 'VIP Manager', 'absolute_url' => 'https://gh.test/2', 'content' => 'Our sites run on WordPress'],
        ]]),
        // Every other source returns nothing useful; a failing source is skipped.
        '*' => Http::response(['jobs' => []]),
    ]);

    $this->artisan('jobs:fetch', ['--no-ai' => true])->assertSuccessful();

    expect(JobListing::where('source', 'company-boards')->pluck('title')->all())->toBe(['Web Developer', 'Backend Developer'])
        ->and(JobListing::where('source', 'company-boards')->first()->company)->toBe('Acme Casino');
});

it('reads Teamtailor and Rippling boards', function () {
    Company::factory()->onBoard(CareersBoard::Teamtailor, 'tt-co')->create();
    Company::factory()->onBoard(CareersBoard::Rippling, 'rp-co')->create();

    $ripplingJob = fn (string $place) => [
        'id' => 'r1', 'name' => 'Software Engineer', 'url' => 'https://ats.rippling.com/rp-co/jobs/r1',
        'department' => ['name' => 'Engineering'], 'locations' => [['name' => $place]],
    ];

    Http::fake([
        'tt-co.teamtailor.com/jobs.rss' => Http::response(<<<'XML'
            <?xml version="1.0" encoding="UTF-8"?>
            <rss version="2.0" xmlns:tt="https://teamtailor.com/locations">
              <channel>
                <title>Careers</title>
                <item>
                  <title>WordPress Developer</title>
                  <description>&lt;p&gt;WPML and Core Web Vitals&lt;/p&gt;</description>
                  <pubDate>Mon, 21 Dec 2026 12:06:59 +0100</pubDate>
                  <link>https://tt-co.teamtailor.com/jobs/1-wordpress-developer</link>
                  <remoteStatus>fully</remoteStatus>
                  <guid>guid-1</guid>
                  <tt:locations><tt:location><tt:city>Amsterdam</tt:city><tt:country>Netherlands</tt:country></tt:location></tt:locations>
                  <tt:department>Tech</tt:department>
                </item>
              </channel>
            </rss>
            XML),
        'ats.rippling.com/api/v2/board/rp-co/jobs*' => Http::response(['items' => [
            $ripplingJob('Remote (Canada)'), $ripplingJob('Remote (Serbia)'),
        ]]),
    ]);

    $jobs = (new CompanyBoardsSource)->fetch()->keyBy('title');

    expect($jobs)->toHaveCount(2)
        ->and($jobs['WordPress Developer']->location)->toBe('Remote: Amsterdam, Netherlands')
        ->and($jobs['WordPress Developer']->description)->toBe('<p>WPML and Core Web Vitals</p>')
        ->and($jobs['WordPress Developer']->tags)->toBe(['Tech'])
        ->and($jobs['WordPress Developer']->postedAt->toDateString())->toBe('2026-12-21')
        ->and($jobs['Software Engineer']->location)->toBe('Remote (Canada) / Remote (Serbia)');
});
