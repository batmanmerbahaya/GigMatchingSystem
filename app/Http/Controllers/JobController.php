<?php

namespace App\Http\Controllers;

use App\Enums\ApplicationStage;
use App\Enums\JobCategory;
use App\Enums\JobStatus;
use App\Enums\PayType;
use App\Http\Requests\CloseJobRequest;
use App\Http\Requests\JobSearchRequest;
use App\Http\Requests\StoreJobRequest;
use App\Http\Requests\UpdateJobRequest;
use App\Models\Application;
use App\Models\Job;
use App\Models\Location;
use App\Models\User;
use App\Support\ComingUp;
use App\Support\JobTracker;
use App\Support\UpNext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class JobController extends Controller
{
    /** Jobs on one page of Find Jobs. */
    private const PER_PAGE = 9;

    /**
     * UC01 Search Job: keyword, faceted filters and sort. Only open jobs
     * appear. There is no ranking or recommendation.
     */
    public function index(JobSearchRequest $request): View|JsonResponse
    {
        $filters = $request->validated();
        $payType = filled($filters['pay_type'] ?? null) ? PayType::from($filters['pay_type']) : null;

        // Every filter except the pay range and the category.
        $base = Job::query()
            ->open()
            ->when($filters['q'] ?? null, function (Builder $query, string $keyword) {
                $like = '%'.addcslashes($keyword, '%_\\').'%';
                $query->where(fn (Builder $inner) => $inner
                    ->where('title', 'like', $like)
                    ->orWhere('description', 'like', $like));
            })
            ->when($filters['state'] ?? null, fn (Builder $query, string $state) => $query
                ->whereHas('location', fn (Builder $location) => $location->where('state', $state)))
            ->when($filters['location_id'] ?? null, fn (Builder $query, $id) => $query->where('location_id', $id))
            ->when($payType, fn (Builder $query, PayType $type) => $query->where('pay_type', $type->value))
            // Date facet: jobs whose period overlaps the chosen range.
            ->when($filters['date_from'] ?? null, fn (Builder $query, $from) => $query->whereDate('end_date', '>=', $from))
            ->when($filters['date_to'] ?? null, fn (Builder $query, $to) => $query->whereDate('start_date', '<=', $to));

        // Pay facet: the pay of every job that matches the other filters, drawn as dots on the slider.
        $payAmounts = $payType
            ? (clone $base)
                ->when($filters['category'] ?? null, fn (Builder $query, $category) => $query->where('category', $category))
                ->orderBy('pay_rate')
                ->limit(500)
                ->pluck('pay_rate')
                ->map(fn ($amount) => (float) $amount)
            : collect();

        $query = (clone $base)
            ->when($filters['pay_min'] ?? null, fn (Builder $query, $min) => $query->where('pay_rate', '>=', $min))
            ->when($filters['pay_max'] ?? null, fn (Builder $query, $max) => $query->where('pay_rate', '<=', $max));

        // Facet counts per category, given every other filter.
        $categoryCounts = (clone $query)->toBase()
            ->select('category')
            ->selectRaw('count(*) as total')
            ->groupBy('category')
            ->pluck('total', 'category');

        $query->when($filters['category'] ?? null, fn (Builder $query, $category) => $query->where('category', $category));

        // The search panels ask for the number of results, and the pay slider's ends and dots, before applying.
        if ($request->expectsJson()) {
            return response()->json([
                'total' => $query->count(),
                'pay' => $payType ? $this->payRange($payType) + ['amounts' => $payAmounts->values()] : null,
            ]);
        }

        match ($filters['sort'] ?? 'newest') {
            'pay_high' => $query->orderByDesc('pay_rate'),
            'pay_low' => $query->orderBy('pay_rate'),
            'earliest' => $query->orderBy('start_date'),
            default => $query->orderByDesc('created_at'),
        };

        $jobs = $query->orderByDesc('id')
            ->with('location', 'employer.contractEntity')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        // The worker's own stage on the listed jobs, shown as a badge on each card.
        $myStages = $request->user()->applications()
            ->whereIn('job_id', $jobs->getCollection()->pluck('id'))
            ->pluck('stage', 'job_id');

        return view('jobs.index', [
            'jobs' => $jobs,
            'filters' => $filters,
            'categories' => JobCategory::cases(),
            'categoryCounts' => $categoryCounts,
            'locations' => Location::groupedByState(),
            'sorts' => JobSearchRequest::SORTS,
            'myStages' => $myStages,
            'busy' => $this->acceptedJobs($request->user()),
            'payTypes' => PayType::cases(),
            'payType' => $payType,
            'payRange' => $payType ? $this->payRange($payType) : null,
            'payAmounts' => $payAmounts,
            'upNext' => UpNext::for($request->user()),
            'comingUp' => ComingUp::for($request->user()),
        ]);
    }

    /**
     * The jobs this worker already has, so that Find Jobs can say whether
     * the dates of another one overlap. It is only information (SRC-12, SRC-15).
     *
     * @return Collection<int, Job>
     */
    private function acceptedJobs(User $worker): Collection
    {
        return Job::query()
            ->whereHas('applications', fn (Builder $query) => $query
                ->where('user_id', $worker->id)
                ->where('stage', ApplicationStage::Accepted->value))
            ->orderBy('start_date')
            ->get(['id', 'title', 'start_date', 'end_date']);
    }

    /**
     * The pay slider's ends for one pay type: the lowest and highest pay of its
     * open jobs, widened a little and rounded to friendly numbers.
     *
     * @return array{floor: int, ceil: int, step: int}
     */
    private function payRange(PayType $type): array
    {
        $stats = Job::query()->open()->where('pay_type', $type->value)
            ->toBase()
            ->selectRaw('min(pay_rate) as low, max(pay_rate) as high')
            ->first();

        $round = $type->sliderRounding();
        [$floor, $ceil] = $stats?->low === null
            ? $type->defaultRange()
            : [
                (int) (floor(((float) $stats->low) * 0.8 / $round) * $round),
                (int) (ceil(((float) $stats->high) * 1.2 / $round) * $round),
            ];

        if ($ceil <= $floor) {
            $ceil = $floor + $round;
        }

        return ['floor' => $floor, 'ceil' => $ceil, 'step' => $type->sliderStep()];
    }

    /**
     * UC02 View Job Details, with Apply (UC03): the side panel of Find Jobs asks for this.
     * Opened as an ordinary address, it leads to Find Jobs with the job open in that panel.
     * Phone numbers are never shown here.
     */
    public function show(Request $request, Job $job): Response|RedirectResponse
    {
        $user = $request->user();

        // An old list or link to a job that was taken or closed in the meantime (SRC-16).
        if ($user->cannot('view', $job)) {
            return redirect()->route('worker.jobs.index')->with('error', 'This job is no longer open.');
        }

        $application = $job->applications()->where('user_id', $user->id)->first();

        if (! $request->ajax()) {
            // A job that is no longer open is not on Find Jobs, but its applicants still have the job tracker.
            return $job->isOpen()
                ? redirect()->to($this->findJobsUrl($job))
                : redirect()->route('applications.show', $application);
        }

        $job->load('location', 'employer.contractEntity');

        // The same address has two answers, so a browser must not mix them up.
        return response()->view('jobs.partials.job-detail', [
            'job' => $job,
            'application' => $application,
            'clashes' => $this->acceptedJobs($user)->filter(fn (Job $taken) => $taken->overlaps($job)),
        ])->header('Vary', 'X-Requested-With');
    }

    /**
     * Find Jobs on the page that lists this job. The part after # tells find.js which job to open.
     */
    private function findJobsUrl(Job $job): string
    {
        $newer = Job::query()->open()
            ->where(fn (Builder $query) => $query
                ->where('created_at', '>', $job->created_at)
                ->orWhere(fn (Builder $same) => $same->where('created_at', $job->created_at)->where('id', '>', $job->id)))
            ->count();
        $page = intdiv($newer, self::PER_PAGE) + 1;

        return route('worker.jobs.index', $page > 1 ? ['page' => $page] : []).'#job-'.$job->id;
    }

    /**
     * UC09 View Posted Job: the Contract Entity's listings that are not closed.
     */
    public function postings(Request $request): View
    {
        $jobs = $request->user()->jobs()
            ->where('status', '!=', JobStatus::Closed->value)
            ->with('location', 'contract.worker')
            ->withWaitingCount()
            ->needsOwnerFirst()
            ->latest()
            ->orderByDesc('id')
            ->paginate(10);

        return view('jobs.postings', [
            'jobs' => $jobs,
            'upNext' => UpNext::for($request->user()),
            'comingUp' => ComingUp::for($request->user()),
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', Job::class);

        return view('jobs.create', $this->formOptions());
    }

    /**
     * Post this job again: the Post Job form with the details of one of the
     * owner's jobs. The dates are left empty and the old job does not change.
     */
    public function repost(Job $job): View
    {
        Gate::authorize('manage', $job);
        Gate::authorize('create', Job::class);

        return view('jobs.create', ['job' => $job->replicate(['start_date', 'end_date'])] + $this->formOptions());
    }

    /**
     * UC08 Post Job.
     */
    public function store(StoreJobRequest $request): RedirectResponse
    {
        $job = new Job($request->validated());
        $job->user_id = $request->user()->id;
        $job->status = JobStatus::Open;
        $job->save();

        return redirect()
            ->route('employer.jobs.show', $job)
            ->with('status', 'Job posted. It now appears in search results.');
    }

    /**
     * UC09 View Posted Job (details) and UC12 Review Applicants.
     */
    public function manage(Job $job): View
    {
        Gate::authorize('manage', $job);

        $job->load('location');

        $applications = $job->applications()
            ->with('worker.gigWorker')
            ->orderBy('applied_at')
            ->orderBy('id')
            ->paginate(10);

        return view('jobs.manage', [
            'job' => $job,
            'applications' => $applications,
            'contract' => $job->contract()->with('worker')->first(),
        ]);
    }

    /**
     * UC10 Edit Posted Job, only until the first application.
     */
    public function edit(Job $job): View
    {
        Gate::authorize('update', $job);

        return view('jobs.edit', ['job' => $job] + $this->formOptions());
    }

    public function update(UpdateJobRequest $request, Job $job): RedirectResponse
    {
        $job->fill($request->validated());
        $job->save();

        return redirect()
            ->route('employer.jobs.show', $job)
            ->with('status', 'Job updated.');
    }

    /**
     * UC11 Close Job. Closing replaces deleting: the job is kept, and every
     * application still at Applied is cancelled and emailed.
     */
    public function close(CloseJobRequest $request, Job $job): RedirectResponse
    {
        $cancelled = JobTracker::close($job, $request->reason(), $request->ownWords());

        return redirect()
            ->route('employer.jobs.show', $job)
            ->with('status', 'Job closed.'.($cancelled > 0 ? ' Pending applicants have been notified.' : ''));
    }

    /**
     * UC16 View History for a Contract Entity: closed jobs.
     */
    public function history(Request $request): View
    {
        $show = in_array($request->query('show'), ['done', 'ended'], true) ? $request->query('show') : 'all';
        $closed = $request->user()->jobs()->where('status', JobStatus::Closed->value);

        // The day the job was Completed or cancelled. A job without a Gig Worker does not change after it is closed.
        $overAt = Application::query()
            ->selectRaw('MAX(COALESCE(ended_at, completed_at))')
            ->whereColumn('job_id', 'jobs.id')
            ->whereNotNull('accepted_at')
            ->toBase();

        $jobs = (clone $closed)
            ->when($show === 'done', fn ($query) => $query->whereHas('contract'))
            ->when($show === 'ended', fn ($query) => $query->whereDoesntHave('contract'))
            ->select('jobs.*')
            ->selectRaw("COALESCE(({$overAt->toSql()}), jobs.updated_at) AS over_at", $overAt->getBindings())
            ->withCasts(['over_at' => 'datetime'])
            ->with('location', 'contract.worker', 'contract.reviews', 'cancelledContract.worker', 'cancelledContract.reviews')
            ->orderByDesc('over_at')
            ->orderByDesc('jobs.id')
            ->paginate(10)
            ->withQueryString();

        return view('jobs.history', [
            'jobs' => $jobs,
            'show' => $show,
            'endedCount' => $closed->whereDoesntHave('contract')->count(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(): array
    {
        return [
            'categories' => JobCategory::cases(),
            'payTypes' => PayType::cases(),
            'locations' => Location::groupedByState(),
            'maxDays' => config('gigs.max_job_days'),
        ];
    }
}
