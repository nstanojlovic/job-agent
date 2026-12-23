<?php

use App\JobSources\WebSearchSource;
use App\Models\JobListing;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'jobagent.anthropic.key' => 'test-key',
        'jobagent.profile_path' => resource_path('candidate/profile.example.md'),
    ]);
});

/** @param  list<string>  $urls */
function searchResults(array $urls): array
{
    return [
        'type' => 'web_search_tool_result',
        'tool_use_id' => 'srv_1',
        'content' => array_map(fn (string $url) => ['type' => 'web_search_result', 'url' => $url, 'title' => 'Job', 'encrypted_content' => 'x'], $urls),
    ];
}

function foundJob(string $company, string $url): array
{
    return ['title' => 'WordPress Developer', 'company' => $company, 'url' => $url, 'location' => 'Remote, Europe', 'summary' => 'Custom themes.', 'apply_by' => '2027-01-10'];
}

it('continues a paused search and keeps only real, open postings', function () {
    Http::fake([
        'api.anthropic.com/*' => Http::sequence()
            ->push(['stop_reason' => 'pause_turn', 'content' => [
                searchResults(['https://www.jobs.test/open?utm_source=x', 'https://jobs.test/closed']),
            ]])
            ->push(['stop_reason' => 'tool_use', 'content' => [
                searchResults(['https://jobs.test/gone', 'https://jobs.test/blocked']),
                ['type' => 'tool_use', 'id' => 't1', 'name' => 'record_jobs', 'input' => ['jobs' => [
                    foundJob('Open Co', 'https://jobs.test/open'),
                    foundJob('Closed Co', 'https://jobs.test/closed'),
                    foundJob('Gone Co', 'https://jobs.test/gone'),
                    foundJob('Blocked Co', 'https://jobs.test/blocked'),
                    foundJob('Made Up Co', 'https://jobs.test/invented'),
                ]]],
            ]]),
        'jobs.test/open' => Http::response('<html><script>var a;</script><p>'.str_repeat('We build WordPress themes. ', 30).'</p></html>'),
        'jobs.test/closed' => Http::response('<p>Oglas je istekao</p>'),
        'jobs.test/gone' => Http::response('', 404),
        'jobs.test/blocked' => Http::response('', 403),
    ]);

    $jobs = app(WebSearchSource::class)->fetch()->keyBy('company');

    expect($jobs->keys()->all())->toBe(['Open Co', 'Blocked Co'])
        ->and($jobs['Open Co']->description)->toContain('We build WordPress themes')->not->toContain('var a')
        ->and($jobs['Open Co']->applyBy->toDateString())->toBe('2027-01-10')
        ->and($jobs['Blocked Co']->description)->toBe('<p>Custom themes.</p>');

    Http::assertNotSent(fn ($request) => $request->url() === 'https://jobs.test/invented');
});

it('stays off unless it is switched on', function () {
    Http::fake(['*' => Http::response(['jobs' => []])]);

    $this->artisan('jobs:fetch', ['--no-ai' => true])->assertSuccessful();

    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'api.anthropic.com'));
    expect(JobListing::count())->toBe(0);
});
