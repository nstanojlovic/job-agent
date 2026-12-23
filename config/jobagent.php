<?php

return [

    /*
    | Claude API. Haiku is cheap and fast enough to screen every job;
    | Sonnet writes the cover letters, where quality matters more.
    */
    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY'),
        'version' => '2023-06-01',
        'screening_model' => env('JOBAGENT_SCREENING_MODEL', 'claude-haiku-5-5'),
        'writing_model' => env('JOBAGENT_WRITING_MODEL', 'claude-sonnet-5-5'),
    ],

    'user_agent' => env('JOBAGENT_USER_AGENT', 'job-agent/1.0 (personal job search)'),

    // Used for API searches (Remotive, Himalayas, Jobicy) ...
    'search_terms' => ['wordpress', 'php', 'laravel', 'woocommerce'],

    // ... and as a cheap pre-filter before anything is sent to Claude.
    // A job is kept if its title or tags contain one of these, or its
    // description has one of `description_keywords`.
    'keywords' => [
        'wordpress', 'word press', 'woocommerce', 'gutenberg', 'php', 'laravel', 'wp ',
        'technical seo', 'web performance',
    ],
    'description_keywords' => ['wordpress', 'laravel'],

    'feeds' => [
        'weworkremotely' => [
            'https://weworkremotely.com/remote-jobs.rss',
            'https://weworkremotely.com/categories/remote-front-end-programming-jobs.rss',
            'https://weworkremotely.com/categories/remote-full-stack-programming-jobs.rss',
            'https://weworkremotely.com/categories/remote-back-end-programming-jobs.rss',
        ],
        'wordpress-jobs' => [
            'https://jobs.wordpress.net/feed/',
        ],
        'realworkfromanywhere' => [
            'https://www.realworkfromanywhere.com/rss.xml',
        ],
        // Ukrainian board. Only remote jobs are kept, and Claude drops the ones that need Ukrainian.
        'dou' => [
            'https://jobs.dou.ua/vacancies/feeds/?category=PHP',
        ],
    ],

    // Read on top of RemoteOK's main feed, which only has the latest ~100 jobs.
    'remoteok' => [
        'tags' => ['wordpress', 'php'],
    ],

    /*
    | justjoin.it listing pages to read (first page only, newest first).
    | Offers there are remote within Poland or worldwide; Claude checks
    | the language and location requirements of each one.
    */
    'justjoinit' => [
        'listings' => [
            'https://justjoin.it/job-offers/remote/php',
            'https://justjoin.it/job-offers/remote?keyword=wordpress',
            'https://justjoin.it/job-offers/remote?keyword=laravel',
        ],
        // Pause between offer-page requests, to stay polite.
        'delay_ms' => 500,
    ],

    // Himalayas searches, each run once per search term (20 results a page).
    // Jobs open to Serbia first, then the newest from any country.
    'himalayas' => [
        'searches' => [
            ['country' => 'Serbia', 'pages' => 3],
            ['country' => null, 'pages' => 1],
        ],
    ],

    /*
    | Careers boards of the companies in the Companies section. Their boards
    | list every department, so only titles with one of the general keywords
    | above, or one of these, go on to Claude. iGaming companies often call a
    | WordPress role "Web Developer" or "Full Stack Developer". A generic title
    | also needs PHP, WordPress or Laravel in its description.
    */
    'company_boards' => [
        'title_keywords' => ['web developer', 'website developer', 'web engineer', 'cms'],
        'generic_title_keywords' => [
            'full stack', 'full-stack', 'fullstack', 'back end', 'back-end', 'backend',
            'software engineer', 'software developer', 'product engineer',
        ],
    ],

    /*
    | Claude with web search, for places without a feed: HelloWorld, Infostud,
    | Joberty, Wellfound, Remote Rocketship and companies' own careers pages.
    | Off by default because it uses API credit: web searches are billed per
    | search on top of tokens. `max_searches` caps one run.
    */
    'web_search' => [
        'enabled' => (bool) env('JOBAGENT_WEB_SEARCH', false),
        'model' => env('JOBAGENT_WEB_SEARCH_MODEL', env('JOBAGENT_WRITING_MODEL', 'claude-sonnet-5-5')),
        'max_searches' => (int) env('JOBAGENT_WEB_SEARCH_MAX', 12),
        'places' => [
            'helloworld.rs', 'poslovi.infostud.com', 'joberty.com', 'remoterocketship.com (Serbia, Europe)',
            'wellfound.com', 'trulyremotework.com', 'larajobs.com', 'LinkedIn job posts',
            'careers pages of WordPress product companies, plugin and theme makers and hosts',
            'careers pages of iGaming, affiliate and media companies (Belgrade, Malta, remote)',
            'job pages on jobs.lever.co, ats.rippling.com, teamtailor.com, personio.com, recruitee.com, ashbyhq.com',
        ],
    ],

    // Jobs older than this are ignored (except on company careers boards).
    'max_age_days' => 30,

    /*
    | Who Claude is screening for, and your CV for cover letters.
    | Both files are git-ignored so your pay floor and personal details
    | stay out of the public repo. Copy the *.example.md files to start.
    */
    'profile_path' => env('JOBAGENT_PROFILE_PATH', resource_path('candidate/profile.md')),
    'cv_path' => env('JOBAGENT_CV_PATH', resource_path('candidate/cv.md')),

    // Comma-separated emails allowed into the Filament panel.
    'admin_emails' => env('JOBAGENT_ADMIN_EMAILS', ''),

    /*
    | Recruiters, staffing and outstaffing firms and talent marketplaces.
    | Jobs from these are dropped before Claude sees them. Matching ignores
    | case and legal suffixes, so "Proxify AB" matches "Proxify".
    */
    'blocked_companies' => [
        'SDF Systems', 'Teamcubate', 'Smart Working', 'Proxify', 'TalentCross',
        'Speedline Hub', 'Toptal', 'Turing', 'Andela', 'Arc', 'Lemon.io',
        'TechBiz Global', 'KDCI', 'Upvanta', 'HumanIT', 'Bet On Talent',
        'ENI-ONE', 'Heads Talent Solutions', 'Jobgether', 'JobLeads', 'Antal',
    ],

];
