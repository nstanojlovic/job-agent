<?php

use App\Enums\CareersBoard;
use App\Enums\OutreachStatus;
use App\Models\Company;
use App\Models\User;
use App\Services\OutreachWriter;
use Database\Seeders\CompanySeeder;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config(['jobagent.admin_emails' => 'me@example.com']);
});

it('shows the companies to the admin', function () {
    Company::factory()->create(['name' => 'Acme Casino', 'headquarters' => 'Malta']);

    $this->actingAs(User::factory()->create(['email' => 'me@example.com']))
        ->get('/admin/companies')
        ->assertOk()
        ->assertSee('Acme Casino');
});

it('shows a company with its outreach draft', function () {
    $company = Company::factory()->onBoard(CareersBoard::Greenhouse, 'acme')->create([
        'name' => 'Acme Casino',
        'outreach_subject' => 'WordPress developer for your affiliate sites',
        'outreach_email' => 'Hi Acme Casino team,',
    ]);

    $this->actingAs(User::factory()->create(['email' => 'me@example.com']))
        ->get("/admin/companies/{$company->id}")
        ->assertOk()
        ->assertSee('WordPress developer for your affiliate sites');
});

it('keeps everyone else out of the companies', function () {
    $this->actingAs(User::factory()->create(['email' => 'someone@example.com']))
        ->get('/admin/companies')
        ->assertForbidden();
});

it('never shows companies on the public landing page', function () {
    Company::factory()->emailed()->create(['name' => 'Secret Operator']);

    $this->get('/')
        ->assertOk()
        ->assertDontSee('Secret Operator');
});

it('dates the email and schedules a follow-up when a company is marked emailed', function () {
    $this->travelTo(now()->setDate(2026, 12, 1));

    $company = Company::factory()->create();
    $company->update(['outreach_status' => OutreachStatus::Emailed]);

    expect($company->contacted_on->toDateString())->toBe('2026-12-01')
        ->and($company->follow_up_on->toDateString())->toBe('2026-12-11')
        ->and(Company::followUpDue()->count())->toBe(0);

    $this->travelTo(now()->setDate(2026, 12, 11));
    expect(Company::followUpDue()->count())->toBe(1);

    $company->update(['outreach_status' => OutreachStatus::Replied]);
    expect($company->fresh()->follow_up_on)->toBeNull()
        ->and(Company::followUpDue()->count())->toBe(0);
});

it('builds a mailto link with the drafted email', function () {
    $company = Company::factory()->make([
        'contact_email' => 'careers@acme.test',
        'outreach_subject' => 'Hello there',
        'outreach_email' => "Line one\n\nLine two",
    ]);

    expect($company->mailtoUrl())->toBe('mailto:careers@acme.test?subject=Hello%20there&body=Line%20one%0A%0ALine%20two');
});

it('drafts an outreach email from the CV with Claude', function () {
    $cv = tempnam(sys_get_temp_dir(), 'cv');
    file_put_contents($cv, 'Senior WordPress developer, 8 years on casino affiliate sites.');
    config(['jobagent.cv_path' => $cv, 'jobagent.anthropic.key' => 'test-key']);

    Http::fake(['api.anthropic.com/*' => Http::response(['content' => [[
        'type' => 'tool_use',
        'name' => 'record_email',
        'input' => ['subject' => 'WordPress developer with affiliate experience', 'body' => "Hi Acme team,\n\nBody."],
    ]]])]);

    $company = Company::factory()->create(['name' => 'Acme', 'about' => 'Casino review sites']);

    app(OutreachWriter::class)->write($company);

    Http::assertSent(fn ($request) => str_contains($request['system'], 'casino affiliate sites')
        && str_contains($request['messages'][0]['content'], 'Casino review sites'));
    expect($company->fresh()->outreach_subject)->toBe('WordPress developer with affiliate experience')
        ->and($company->fresh()->outreach_email)->toBe("Hi Acme team,\n\nBody.");

    unlink($cv);
});

it('seeds companies from the CSV without overwriting my edits', function () {
    Company::factory()->create([
        'name' => 'Betsson Group',
        'about' => 'My own description',
        'careers_board' => null,
        'outreach_status' => OutreachStatus::Emailed,
    ]);

    $this->seed(CompanySeeder::class);

    $betsson = Company::where('name', 'Betsson Group')->sole();

    expect(Company::count())->toBeGreaterThan(20)
        ->and($betsson->about)->toBe('My own description')
        ->and($betsson->careers_board)->toBe(CareersBoard::Greenhouse)
        ->and($betsson->careers_board_slug)->toBe('betsson')
        ->and($betsson->outreach_status)->toBe(OutreachStatus::Emailed);

    $count = Company::count();
    $this->seed(CompanySeeder::class);
    expect(Company::count())->toBe($count);
});
