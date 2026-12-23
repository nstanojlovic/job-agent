<?php

namespace App\Livewire;

use App\Enums\JobFit;
use App\Enums\JobRegion;
use App\Enums\JobStatus;
use App\Filament\Resources\JobListings\JobListingResource;
use App\Models\JobListing;
use Filament\Facades\Filament;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The private job board (/tracker): one searchable list of the jobs that suit
 * me. Same data as the Filament "Jobs" page. Jobs Claude rejected, or hasn't
 * read yet, never show up here.
 */
class JobTracker extends Component
{
    /** Tab key => label. */
    public const TABS = [
        'review' => 'New',
        'saved' => 'Saved',
        'progress' => 'In progress',
        'closing' => 'Closing soon',
        'closed' => 'Skipped / rejected',
        'all' => 'All',
    ];

    /** Sort key => label. */
    public const SORTS = [
        'fit' => 'Best fit',
        'newest' => 'Newest',
        'deadline' => 'Deadline',
        'company' => 'Company A–Z',
    ];

    private const PER_PAGE = 30;

    #[Url(except: 'review')]
    public string $tab = 'review';

    #[Url(except: '')]
    public string $search = '';

    /** 'open' (Serbia, Europe or worldwide) or a JobRegion value. */
    #[Url(except: '')]
    public string $region = '';

    #[Url(except: '')]
    public string $fit = '';

    #[Url(except: '')]
    public string $source = '';

    #[Url(except: 'fit')]
    public string $sort = 'fit';

    public int $limit = self::PER_PAGE;

    /** Runs on every request, including Livewire updates, so status changes are protected too. */
    public function boot(): void
    {
        abort_unless(self::canView(), 403);
    }

    public static function canView(): bool
    {
        return (bool) auth()->user()?->canAccessPanel(Filament::getPanel('admin'));
    }

    /** Any change to the filters starts again from the top of the list. */
    public function updated(string $property): void
    {
        if ($property !== 'limit') {
            $this->limit = self::PER_PAGE;
        }
    }

    public function setTab(string $tab): void
    {
        $this->tab = array_key_exists($tab, self::TABS) ? $tab : 'review';
        $this->limit = self::PER_PAGE;
        $this->forgetJobs();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'region', 'fit', 'source', 'limit');
        $this->forgetJobs();
    }

    public function showMore(): void
    {
        $this->limit += self::PER_PAGE;
    }

    public function updateStatus(int $id, string $status): void
    {
        JobListing::findOrFail($id)->update(['status' => JobStatus::from($status)]);

        $this->forgetJobs();
    }

    public function toggleSaved(int $id): void
    {
        $job = JobListing::findOrFail($id);

        // The star only moves a job between New and Saved, never undoes an application.
        $status = match ($job->status) {
            JobStatus::Saved => JobStatus::New,
            JobStatus::New => JobStatus::Saved,
            default => $job->status,
        };

        $this->updateStatus($id, $status->value);
    }

    /** @return Collection<int, JobListing> Everything that matches the tab and filters. */
    #[Computed]
    public function jobs(): Collection
    {
        $query = $this->applyTab(JobListing::query(), $this->tab)
            // The full posting is long and isn't shown in the list.
            ->select([
                'id', 'source', 'url', 'title', 'company', 'location', 'salary', 'employment_type', 'posted_at',
                'found_on', 'apply_by', 'status', 'fit', 'ai_score', 'ai_reason', 'notes',
            ]);

        if (filled($this->search)) {
            $term = '%'.trim($this->search).'%';
            $query->where(fn (Builder $q) => $q
                ->where('company', 'like', $term)
                ->orWhere('title', 'like', $term)
                ->orWhere('tags', 'like', $term)
                ->orWhere('notes', 'like', $term));
        }

        if ($fit = JobFit::tryFrom($this->fit)) {
            $query->where('fit', $fit);
        }

        if (filled($this->source)) {
            $query->where('source', $this->source);
        }

        $jobs = $this->applySort($query)->get();

        // The region is read from free text, so these two happen in PHP.
        if ($this->region === 'open') {
            $jobs = $jobs->filter(fn (JobListing $job) => $job->region()->isOpenToSerbia());
        } elseif ($region = JobRegion::tryFrom($this->region)) {
            $jobs = $jobs->filter(fn (JobListing $job) => $job->region() === $region);
        }

        if ($this->sort === 'fit') {
            // Stable sort: within each fit, jobs that name another country go last.
            $jobs = $jobs->sortBy(fn (JobListing $job) => ($job->fit?->rank() ?? 3) * 2
                + ($job->region() === JobRegion::Elsewhere ? 1 : 0));
        }

        return $jobs->values();
    }

    /** @return array<string, int> */
    #[Computed]
    public function counts(): array
    {
        return collect(self::TABS)
            ->keys()
            ->mapWithKeys(fn (string $tab) => [$tab => $this->applyTab(JobListing::query(), $tab)->count()])
            ->all();
    }

    /** Collected, but Claude hasn't read them yet. */
    #[Computed]
    public function unscreened(): int
    {
        return JobListing::unscored()->where('status', JobStatus::New)->count();
    }

    /** @return array<string, string> Source => label, for sources with a job on the board. */
    #[Computed]
    public function sources(): array
    {
        return $this->applyTab(JobListing::query(), 'all')
            ->distinct()
            ->pluck('source')
            ->mapWithKeys(fn (string $source) => [$source => JobListing::SOURCE_LABELS[$source] ?? $source])
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->all();
    }

    public function isFiltered(): bool
    {
        return filled($this->search) || filled($this->region) || filled($this->fit) || filled($this->source);
    }

    private function applyTab(Builder $query, string $tab): Builder
    {
        $query->suitsMe();

        return match ($tab) {
            'saved' => $query->where('status', JobStatus::Saved),
            'progress' => $query->whereIn('status', JobStatus::inProgress())->where('status', '!=', JobStatus::Saved),
            'closing' => $query
                ->whereIn('status', [JobStatus::New, ...JobStatus::inProgress()])
                ->whereBetween('apply_by', [today(), today()->addDays(7)]),
            'closed' => $query->whereIn('status', JobStatus::closed()),
            'all' => $query->where('status', '!=', JobStatus::Hidden),
            default => $query->where('status', JobStatus::New),
        };
    }

    private function applySort(Builder $query): Builder
    {
        match ($this->sort) {
            'newest' => $query->orderByRaw('coalesce(posted_at, found_on) desc'),
            'deadline' => $query->orderByRaw('apply_by is null')->orderBy('apply_by'),
            'company' => $query->orderBy('company'),
            default => $query->orderByRaw(JobListingResource::FIT_ORDER)->orderByDesc('ai_score'),
        };

        return $query->orderByDesc('found_on')->orderByDesc('id');
    }

    private function forgetJobs(): void
    {
        unset($this->jobs, $this->counts, $this->sources);
    }

    public function render(): View
    {
        return view('livewire.job-tracker', [
            'statuses' => collect(JobStatus::cases())->reject(fn (JobStatus $s) => $s === JobStatus::Hidden),
            'fits' => JobFit::cases(),
            'regions' => JobRegion::cases(),
        ]);
    }
}
