<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Jobs that suit me · job-agent</title>
    @include('partials.theme')
    <style>
        .wrap { max-width: 64rem; }
        .board { padding-top: 3.5rem; }

        .intro { text-align: center; }
        .intro h1 { font-size: clamp(2rem, 5vw, 2.75rem); line-height: 1.1; letter-spacing: -0.025em; text-wrap: balance; }
        .intro p { margin: 0.75rem auto 0; max-width: 38rem; color: var(--muted-foreground); text-wrap: balance; }

        /* Search */
        .search { position: relative; max-width: 40rem; margin: 1.75rem auto 0; }
        .search svg { position: absolute; left: 1.25rem; top: 50%; translate: 0 -50%; color: var(--muted-foreground); pointer-events: none; }
        .search input {
            width: 100%; font: inherit; color: var(--foreground);
            background: var(--card); border: 1px solid var(--border); border-radius: 999px;
            padding: 0.85rem 1.25rem 0.85rem 3rem;
        }
        .search input::placeholder { color: var(--muted-foreground); }
        .search input:focus { outline: none; border-color: var(--accent); }

        /* Tabs */
        .tabs { display: flex; gap: 0.25rem; margin: 2rem 0 0; padding: 0 0 0.25rem; list-style: none; overflow-x: auto; scrollbar-width: none; }
        .tabs button {
            font: 500 0.875rem/1 var(--sans); color: var(--muted-foreground); white-space: nowrap;
            background: none; border: 0; border-radius: 999px; padding: 0.6rem 0.9rem; cursor: pointer;
        }
        .tabs button:hover { color: var(--foreground); }
        .tabs button[aria-current="true"] { background: var(--muted); color: var(--foreground); }
        .tabs .count { margin-left: 0.4rem; font-variant-numeric: tabular-nums; color: var(--muted-foreground); }
        .tabs button[aria-current="true"] .count { color: var(--accent); }

        /* Filters */
        .filters { display: flex; flex-wrap: wrap; gap: 0.5rem; margin-top: 0.75rem; padding: 0.5rem; background: var(--card); border: 1px solid var(--border); border-radius: 0.75rem; }
        .select {
            appearance: none; font: 500 0.875rem/1.25 var(--sans); color: var(--foreground); cursor: pointer;
            background: var(--background) url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' fill='none' stroke='%23909297' stroke-width='1.75' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m3 4.5 3 3 3-3'/%3E%3C/svg%3E") no-repeat right 0.7rem center;
            border: 1px solid transparent; border-radius: 0.5rem; padding: 0.55rem 2rem 0.55rem 0.8rem; max-width: 100%;
        }
        .select:hover { border-color: var(--border); }
        .select.is-set { border-color: var(--accent-soft); color: var(--accent); }
        .select option { color: var(--foreground); background: var(--card); }
        .filters .sort { margin-left: auto; }

        .summary { display: flex; flex-wrap: wrap; gap: 0.25rem 1rem; align-items: baseline; margin: 1.25rem 0 0.75rem; font-size: 0.875rem; color: var(--muted-foreground); }
        .summary strong { color: var(--foreground); font-weight: 600; }
        .link { font: inherit; color: var(--accent); background: none; border: 0; padding: 0; cursor: pointer; }
        .link:hover { text-decoration: underline; }

        /* Job list */
        .jobs { margin: 0; padding: 0; list-style: none; display: grid; gap: 0.5rem; }
        .job {
            display: grid; grid-template-columns: 3rem minmax(0, 1fr) auto; gap: 0 1rem;
            background: var(--card); border: 1px solid var(--border); border-radius: 0.75rem; padding: 1rem;
        }
        .job:hover { border-color: #3a3d42; }
        .avatar {
            width: 3rem; height: 3rem; border-radius: 0.5rem; display: grid; place-items: center;
            font-size: 1.125rem; font-weight: 600;
            background: hsl(var(--hue) 28% 19%); color: hsl(var(--hue) 65% 78%);
        }
        .role { font-size: 1.0625rem; line-height: 1.35; letter-spacing: -0.01em; overflow-wrap: anywhere; }
        .company { color: var(--muted-foreground); font-size: 0.9375rem; }

        .meta { display: flex; flex-wrap: wrap; align-items: center; gap: 0.3rem 0.9rem; margin: 0.45rem 0 0; padding: 0; list-style: none; font-size: 0.8125rem; color: var(--muted-foreground); }
        .meta li { display: inline-flex; align-items: center; gap: 0.35rem; min-width: 0; }
        .meta svg { flex: none; }
        .meta .text { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 20rem; }
        .meta .pay { background: rgb(95 196 141 / 0.14); color: var(--good); font-weight: 600; border-radius: 999px; padding: 0.1rem 0.6rem; }
        .meta .open { color: var(--good); font-weight: 600; }
        .meta .fit { font-weight: 600; }
        .meta .fit-High { color: var(--accent); }
        .meta .urgent { color: #f27b7b; }
        .meta .soon { color: var(--accent); }

        .why { margin-top: 0.6rem; font-size: 0.875rem; }
        .why summary { display: inline-block; cursor: pointer; color: var(--muted-foreground); list-style: none; }
        .why summary::-webkit-details-marker { display: none; }
        .why summary::after { content: ' +'; }
        .why[open] summary::after { content: ' −'; }
        .why summary:hover { color: var(--foreground); }
        .why p { margin: 0.5rem 0 0; line-height: 1.6; max-width: 65ch; overflow-wrap: anywhere; }
        .why .links { display: flex; flex-wrap: wrap; gap: 0.25rem 1.25rem; }

        .side { display: flex; flex-direction: column; align-items: flex-end; gap: 0.4rem; font-size: 0.8125rem; color: var(--muted-foreground); text-align: right; }
        .star { background: none; border: 0; padding: 0.35rem; margin: -0.35rem -0.35rem 0 0; color: var(--muted-foreground); cursor: pointer; line-height: 0; }
        .star:hover, .star[aria-pressed="true"] { color: var(--accent); }
        .star[aria-pressed="true"] svg { fill: currentColor; }
        .side .select { font-size: 0.8125rem; padding: 0.35rem 1.75rem 0.35rem 0.65rem; border-color: var(--border); }

        .more { display: block; margin: 1.25rem auto 0; font: 500 0.9375rem/1 var(--sans); border-radius: 999px; }
        .empty { padding: 3rem 1rem; text-align: center; color: var(--muted-foreground); border: 1px dashed var(--border); border-radius: 0.75rem; }
        .empty p { margin: 0 0 0.5rem; }

        .site-footer { margin-top: 4rem; }
        .sr-only { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
        [wire\:loading].loading-bar { position: fixed; inset: 0 0 auto; height: 2px; background: var(--accent); z-index: 60; }

        @media (max-width: 40rem) {
            .wrap { padding: 0 1rem; }
            .board { padding-top: 2rem; }
            .filters .select { flex: 1 1 calc(50% - 0.25rem); min-width: 0; }
            .filters .sort { margin-left: 0; }
            .job { grid-template-columns: 2.5rem minmax(0, 1fr); gap: 0 0.75rem; }
            .avatar { width: 2.5rem; height: 2.5rem; font-size: 1rem; }
            .meta .text { max-width: 14rem; }
            .side { grid-column: 1 / -1; flex-direction: row; align-items: center; gap: 0.75rem; margin-top: 0.75rem; }
            .star { margin: 0 0 0 -0.35rem; }
            .side span, .side time { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
            .side time { flex: none; }
            .side .select { margin-left: auto; min-width: 0; }
        }
    </style>
</head>
<body>

<main class="wrap board">
    <livewire:job-tracker />
</main>

<footer class="site-footer">
    <div class="wrap">
        <span>Private, only you can see this</span>
        <a href="{{ url('/admin') }}">Dashboard</a>
        <a href="{{ url('/admin/companies') }}">Companies</a>
    </div>
</footer>

</body>
</html>
