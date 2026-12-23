<div>
    @php
        use App\Enums\JobRegion;
        use App\Enums\JobStatus;
        use App\Filament\Resources\JobListings\JobListingResource;

        $total = $this->jobs->count();
    @endphp

    <div wire:loading class="loading-bar" aria-hidden="true"></div>

    <header class="intro">
        <h1>Jobs that suit me</h1>
        <p>WordPress, Laravel and PHP roles from direct employers, in English or Serbian, collected every morning and read by Claude.</p>
    </header>

    <div class="search">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg>
        <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search role, company or tech" aria-label="Search jobs">
    </div>

    <ul class="tabs" role="list">
        @foreach (\App\Livewire\JobTracker::TABS as $key => $label)
            <li>
                <button type="button" wire:click="setTab('{{ $key }}')" aria-current="{{ $tab === $key ? 'true' : 'false' }}">{{ $label }}<span class="count">{{ $this->counts[$key] }}</span></button>
            </li>
        @endforeach
    </ul>

    <div class="filters">
        <select @class(['select', 'is-set' => $region !== '']) wire:model.live="region" aria-label="Location">
            <option value="">All locations</option>
            <option value="open">Open to Serbia</option>
            @foreach ($regions as $option)
                <option value="{{ $option->value }}">{{ $option->getLabel() }}</option>
            @endforeach
        </select>
        <select @class(['select', 'is-set' => $fit !== '']) wire:model.live="fit" aria-label="Fit">
            <option value="">Any fit</option>
            @foreach ($fits as $option)
                <option value="{{ $option->value }}">{{ $option->getLabel() }} fit</option>
            @endforeach
        </select>
        <select @class(['select', 'is-set' => $source !== '']) wire:model.live="source" aria-label="Source">
            <option value="">All sources</option>
            @foreach ($this->sources as $value => $label)
                <option value="{{ $value }}">{{ $label }}</option>
            @endforeach
        </select>
        <select class="select sort" wire:model.live="sort" aria-label="Sort by">
            @foreach (\App\Livewire\JobTracker::SORTS as $value => $label)
                <option value="{{ $value }}">{{ $label }}</option>
            @endforeach
        </select>
    </div>

    <p class="summary">
        <strong>{{ $total }} {{ Str::plural('job', $total) }}</strong>
        @if ($this->isFiltered())
            <button type="button" class="link" wire:click="clearFilters">Clear filters</button>
        @endif
        @if ($this->unscreened > 0)
            <span>{{ $this->unscreened }} more waiting for Claude to read them</span>
        @endif
    </p>

    @if ($total === 0)
        <div class="empty">
            @if ($this->isFiltered())
                <p>No jobs match these filters.</p>
                <button type="button" class="link" wire:click="clearFilters">Clear filters</button>
            @else
                <p>Nothing here right now. New jobs arrive every morning.</p>
            @endif
        </div>
    @else
        <ol class="jobs" role="list">
            @foreach ($this->jobs->take($limit) as $job)
                @php
                    $company = $job->company ?? 'Unknown company';
                    $jobRegion = $job->region();
                    $notes = $job->notes ?: $job->ai_reason;
                    $date = $job->posted_at ?? $job->found_on;
                    $deadlineClass = match (JobListingResource::deadlineColor($job->apply_by)) {
                        'danger' => 'urgent',
                        'warning' => 'soon',
                        default => '',
                    };
                @endphp
                <li wire:key="job-{{ $job->id }}" class="job">
                    <span class="avatar" style="--hue: {{ crc32($company) % 360 }}" aria-hidden="true">{{ Str::upper(Str::substr($company, 0, 1)) }}</span>

                    <div>
                        <h2 class="role">
                            @if ($job->url)
                                <a href="{{ $job->url }}" target="_blank" rel="noopener noreferrer">{{ $job->title }}</a>
                            @else
                                {{ $job->title }}
                            @endif
                        </h2>
                        <div class="company">{{ $company }}</div>

                        <ul class="meta" role="list">
                            @if ($job->salary)
                                <li class="pay"><span class="text" title="{{ $job->salary }}">{{ $job->salary }}</span></li>
                            @endif
                            @if ($job->fit)
                                <li class="fit fit-{{ $job->fit->value }}">{{ $job->fit->getLabel() }} fit</li>
                            @endif
                            @if ($jobRegion->isOpenToSerbia())
                                <li class="open">Open to Serbia</li>
                            @endif
                            @if ($job->location)
                                <li>
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s7-6.2 7-11.5A7 7 0 0 0 5 9.500C5 14.800 12 21 12 21Z"/><circle cx="12" cy="9.500" r="2.500"/></svg>
                                    <span class="text" title="{{ $job->location }}">{{ $job->location }}</span>
                                </li>
                            @endif
                            @if ($job->employment_type)
                                <li>
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="7" width="18" height="13" rx="2"/><path d="M8 7V4h8v3"/></svg>
                                    <span class="text" title="{{ $job->employment_type }}">{{ $job->employment_type }}</span>
                                </li>
                            @endif
                            @if ($job->apply_by)
                                <li class="{{ $deadlineClass }}">
                                    {{ $job->apply_by->lt(today()) ? 'Deadline passed' : 'Apply by '.$job->apply_by->format('j M') }}
                                </li>
                            @endif
                        </ul>

                        {{-- Livewire would otherwise close this again on every update. --}}
                        <details class="why" wire:ignore.self>
                            <summary>Why it fits</summary>
                            <p>{{ $notes ?: 'No notes yet.' }}</p>
                            <p class="links">
                                <a class="link" href="{{ JobListingResource::getUrl('view', ['record' => $job], panel: 'admin') }}">Cover letter and details</a>
                                <a class="link" href="{{ JobListingResource::getUrl('edit', ['record' => $job], panel: 'admin') }}">Edit</a>
                            </p>
                        </details>
                    </div>

                    <div class="side">
                        @if (in_array($job->status, [JobStatus::New, JobStatus::Saved], true))
                            <button type="button" class="star" wire:click="toggleSaved({{ $job->id }})"
                                    aria-pressed="{{ $job->status === JobStatus::Saved ? 'true' : 'false' }}" title="{{ $job->status === JobStatus::Saved ? 'Remove from saved' : 'Save' }}">
                                <span class="sr-only">Save {{ $job->title }}</span>
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linejoin="round" aria-hidden="true"><path d="m12 3.500 2.600 5.400 5.900.8-4.300 4.100 1.100 5.900-5.300-2.900-5.300 2.900 1.100-5.900L3.500 9.700l5.900-.8L12 3.500Z"/></svg>
                            </button>
                        @endif
                        <span>{{ $job->sourceLabel() }}</span>
                        @if ($date)
                            <time datetime="{{ $date->toDateString() }}">{{ $date->isToday() ? 'Today' : Str::ucfirst($date->diffForHumans(['options' => \Carbon\CarbonInterface::ONE_DAY_WORDS])) }}</time>
                        @endif
                        <select class="select" aria-label="Status of {{ $job->title }}"
                                wire:change="updateStatus({{ $job->id }}, $event.target.value)">
                            @foreach ($statuses as $status)
                                <option value="{{ $status->value }}" @selected($job->status === $status)>{{ $status->getLabel() }}</option>
                            @endforeach
                        </select>
                    </div>
                </li>
            @endforeach
        </ol>

        @if ($total > $limit)
            <button type="button" class="btn more" wire:click="showMore">Show more ({{ $total - $limit }} left)</button>
        @endif
    @endif
</div>
