# job-agent

Personal job-search agent for Nemanja Stanojlović (WordPress/Laravel developer, Belgrade). Every morning it collects WordPress/PHP jobs, has Claude screen and score them, and lists matches in a private Filament dashboard with one-click cover letters. Public, portfolio-ready repo.

- Live: https://jobs.anonemus.dev (public landing page), /admin (private dashboard)
- Repo: github.com/nstanojlovic/job-agent

## Working with Nemanja

- Describes himself as new to AI-assisted dev tooling. Give exact commands and say where to run them; explain *why* briefly.
- Prefers that you just do the work, then summarize what changed and what he needs to run.
- Commits go under his personal identity: `Nemanja Stanojlović <nstanojlovic@hotmail.com>` (`includeIf` for `~/Personal-Sites/`). Remote uses the `github-personal` SSH host alias.

## Stack

Laravel 13, Filament 5, Livewire 4, PHP 8.5 on the server. Claude API via Laravel's HTTP client (no SDK). SQLite locally, MySQL in production.

## How it works

- `php artisan jobs:fetch` (scheduled daily 08:07 Europe/Belgrade in `routes/console.php`):
  1. Sources in `app/JobSources/` behind the `JobSource` interface: Remotive API, RemoteOK API, We Work Remotely RSS, jobs.wordpress.net RSS (`RssSource`), justjoin.it (`JustJoinItSource`: no public API and robots.txt disallows `/api/`, so it reads the JSON that the listing pages embed via `NextFlight`, then opens each *new* offer page once for description + required languages), LaraJobs RSS (`LaraJobsSource`, `job:` namespace, empty descriptions), Himalayas search API (jobs open to Serbia first, then a page from any country), Jobicy API (asks for runs not at minute 00, hence 08:07), Real Work From Anywhere RSS, DOU RSS (`DouSource`, remote jobs only). A failing source is logged and skipped.
  2. Cheap keyword + age pre-filter (`config/jobagent.php`: `keywords`, `max_age_days`).
  3. `JobScreener` → Claude Haiku via forced tool use (`record_assessment`): verdict `match|agency|language|location|irrelevant`, score 0–100, reason. Non-matches are auto-hidden.
  Also `CompanyBoardsSource`: reads the public job feeds (Greenhouse, Lever, Workable, SmartRecruiters, Ashby, Recruitee, Personio, Teamtailor, Rippling) of every company in the Companies section that has `careers_board` + `careers_board_slug`. Saves `board_open_jobs` / `board_error` / `board_checked_at` on each company; one broken board doesn't stop the others. Its jobs skip the age filter (still open = still relevant) and are kept only if the *title* matches `keywords` or `company_boards.title_keywords`; a title from `generic_title_keywords` ("Backend Developer") also needs PHP/WordPress/Laravel in the description.
  `WebSearchSource` (Claude + web search tool) covers sites without a feed. Off unless `JOBAGENT_WEB_SEARCH=true`, because it uses API credit. Links must come from a real search result and the page must still be open.
  A company that *rejected* me is dropped entirely; *skipping* a role only drops that role.
- Private job board at `/tracker` (`app/Livewire/JobTracker.php`): RemoteTed-style list, no header. Shows only `JobListing::suitsMe()` jobs (Claude matches, manual ones, or ones already acted on), never unscreened ones. Location labels come from `App\Enums\JobRegion` and never reject a job.
- `CoverLetterWriter` → Claude Sonnet, grounded only in the CV file.
- Companies section (`app/Filament/Resources/Companies/`, model `Company`): iGaming / affiliate companies to approach directly. Outreach status (`OutreachStatus`), marking one emailed sets `contacted_on` and `follow_up_on` (+10 days); due follow-ups show as a red nav badge and a tab. `OutreachWriter` → Claude Sonnet drafts a speculative email (subject + body) from the CV and the company's `about`/`notes`; "Open in mail app" is a `mailto:` link, sending stays manual. Seed/refresh the list with `php artisan db:seed --class=CompanySeeder` (from `igaming-companies.csv` and `php-companies.csv` in `database/seeders/data/`; matches by name, only fills empty fields, never touches outreach fields). Companies are private: never on the landing page.
- Filament resource `app/Filament/Resources/JobListings/`: list sorted by fit, inline status, View page with "Draft cover letter" / "Mark applied".
- Public landing page `resources/views/landing.blade.php` + `app/Support/FunnelStats.php`: aggregate counts only (cached 10 min). Never expose titles, companies or application statuses.

## Private data (never commit)

- `resources/candidate/profile.md` (includes pay floor) and `cv.md` are git-ignored; `*.example.md` are committed. In production they live in `/home/forge/private/` and are pointed to by `JOBAGENT_PROFILE_PATH` / `JOBAGENT_CV_PATH`.
- Panel access is restricted to `JOBAGENT_ADMIN_EMAILS` (`User::canAccessPanel`).
- `ANTHROPIC_API_KEY` only in `.env`.

## Production (Forge)

- Server `161.35.174.2`, site `jobs.anonemus.dev`, user `forge`, no website isolation, **zero-downtime off**, MySQL DB `job_agent`.
- Deploy script: `git pull`, `composer install --no-dev`, FPM reload, `migrate --force`, `optimize`, `filament:optimize`. **No npm build** (server Node is too old for Vite 8 and nothing needs it).
- Scheduler: Forge scheduled job every minute, `php /home/forge/jobs.anonemus.dev/artisan schedule:run`.
- Config is cached: after changing env in Forge, redeploy or run `php artisan optimize`.

## Design (landing page)

Inline CSS, Bricolage Grotesque (Bunny Fonts). Tokens `--paper`, `--ink`, `--slate`, `--rule`, `--sieve` (blue), `--match` (green), with a `prefers-color-scheme: dark` palette. The memorable element is the live screening funnel.

## Known quirks / ideas

- RemoteOK often returns 0 relevant jobs (its API only returns the latest ~100 postings; the `php` and `wordpress` tags are read too).
- Profile states pay floor in monthly and yearly/USD equivalents because Haiku once got salary math wrong.
- justjoin.it: skills are strings on listing pages but objects on offer pages. Only page 1 of each listing URL is readable (pagination is via the API), so keep listing URLs narrow (e.g. `remote/php`). Many offers are Polish-only; the screener's `language` verdict handles those. If the site changes its Next.js markup, the source will return 0 jobs.
- Company boards: slugs in the seed CSV were taken from public job URLs but not all were tested against the APIs; a wrong one shows as "Board error" on the company. EU-hosted Greenhouse boards use the normal `boards-api.greenhouse.io` host. Jobvite has no reader, so those companies are tracked without auto-checks.
- Ideas: Belgrade job boards (check terms first), a rescreen command, notifications.

---

<!-- Below: generated by Laravel Boost. Keep project notes above this line. -->

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.4. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain—don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.
- Activate the `deploying-to-cloud` skill whenever deploying to Laravel Cloud, configuring Cloud environments or resources, using the Cloud CLI, or troubleshooting Cloud deployments.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== pest/core rules ===

# Pest

- This project uses Pest. Create tests with `php artisan make:test --pest {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.
- Do not delete tests or test files without approval. They are part of the application.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/pest` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

</laravel-boost-guidelines>
