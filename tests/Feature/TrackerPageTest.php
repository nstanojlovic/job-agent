<?php

use App\Enums\AiVerdict;
use App\Enums\JobFit;
use App\Enums\JobRegion;
use App\Enums\JobStatus;
use App\Livewire\JobTracker;
use App\Models\JobListing;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    config(['jobagent.admin_emails' => 'me@example.com']);
});

function trackedJob(array $attributes = []): JobListing
{
    return JobListing::create([
        'source' => 'Manual', 'added_manually' => true, 'status' => JobStatus::New,
        'company' => 'Acme Web', 'title' => 'WordPress Developer',
        ...$attributes,
    ]);
}

it('sends guests to the login page', function () {
    $this->get('/tracker')->assertRedirect('/admin/login');
});

it('keeps everyone but the admin out', function () {
    $this->actingAs(User::factory()->create(['email' => 'someone@example.com']))
        ->get('/tracker')
        ->assertForbidden();
});

it('lists jobs for the admin', function () {
    trackedJob(['notes' => 'Close to the profile.']);

    $this->actingAs(User::factory()->create(['email' => 'me@example.com']))
        ->get('/tracker')
        ->assertOk()
        ->assertSee('Acme Web')
        ->assertSee('Close to the profile.');
});

it('filters by tab and changes status inline', function () {
    $new = trackedJob();
    $applied = trackedJob(['company' => 'Beta Labs', 'status' => JobStatus::Applied]);

    $this->actingAs(User::factory()->create(['email' => 'me@example.com']));

    Livewire::test(JobTracker::class)
        ->assertSee('Acme Web')
        ->assertDontSee('Beta Labs')
        ->call('setTab', 'progress')
        ->assertSee('Beta Labs')
        ->assertDontSee('Acme Web')
        ->call('updateStatus', $applied->id, JobStatus::Interview->value);

    expect($applied->fresh()->status)->toBe(JobStatus::Interview)
        ->and($new->fresh()->status)->toBe(JobStatus::New);
});

it('only shows jobs that suit me', function () {
    trackedJob(['company' => 'Good Match', 'added_manually' => false, 'ai_verdict' => AiVerdict::Match, 'ai_scored_at' => now()]);
    trackedJob(['company' => 'Not Read Yet', 'added_manually' => false]);
    trackedJob(['company' => 'Rejected Agency', 'added_manually' => false, 'ai_verdict' => AiVerdict::Agency, 'ai_scored_at' => now(), 'status' => JobStatus::Hidden]);

    $this->actingAs(User::factory()->create(['email' => 'me@example.com']));

    Livewire::test(JobTracker::class)
        ->assertSee('Good Match')
        ->assertDontSee('Not Read Yet')
        ->assertDontSee('Rejected Agency')
        ->assertSee('1 more waiting for Claude')
        ->call('setTab', 'all')
        ->assertDontSee('Not Read Yet')
        ->assertDontSee('Rejected Agency');
});

it('filters by location and puts jobs from other countries last', function () {
    trackedJob(['company' => 'US Shop', 'location' => 'Remote: United States', 'fit' => JobFit::High]);
    trackedJob(['company' => 'Euro Shop', 'location' => 'Remote, Europe', 'fit' => JobFit::High]);
    trackedJob(['company' => 'Medium Shop', 'location' => 'Worldwide', 'fit' => JobFit::Medium]);

    $this->actingAs(User::factory()->create(['email' => 'me@example.com']));

    Livewire::test(JobTracker::class)
        ->assertSeeInOrder(['Euro Shop', 'US Shop', 'Medium Shop'])
        ->set('region', 'open')
        ->assertSee('Euro Shop')
        ->assertDontSee('US Shop')
        ->call('clearFilters')
        ->assertSee('US Shop');
});

it('saves a job with the star without touching applications', function () {
    $new = trackedJob();
    $applied = trackedJob(['company' => 'Beta Labs', 'status' => JobStatus::Applied]);

    $this->actingAs(User::factory()->create(['email' => 'me@example.com']));

    Livewire::test(JobTracker::class)->call('toggleSaved', $new->id)->call('toggleSaved', $applied->id);

    expect($new->fresh()->status)->toBe(JobStatus::Saved)
        ->and($applied->fresh()->status)->toBe(JobStatus::Applied);
});

it('reads the region from a free-text location', function (?string $location, JobRegion $region) {
    expect(JobRegion::fromLocation($location))->toBe($region);
})->with([
    ['Remote: Serbia and 43 more', JobRegion::Serbia],
    ['Belgrade office, hybrid', JobRegion::Serbia],
    ['Remote (worldwide)', JobRegion::Worldwide],
    ['Anywhere in the World', JobRegion::Worldwide],
    ['Remote, Europe', JobRegion::Europe],
    ['Remote (CET hours)', JobRegion::Europe],
    ['European Union only', JobRegion::Elsewhere],
    ['US Only', JobRegion::Elsewhere],
    ['Remote, Poland', JobRegion::Elsewhere],
    ['Remote (office: Warszawa, PL)', JobRegion::Unknown],
    ['Remote', JobRegion::Unknown],
    [null, JobRegion::Unknown],
]);
