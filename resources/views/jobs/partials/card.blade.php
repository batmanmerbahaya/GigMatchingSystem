{{--
    An open job as a ticket torn down its side: the job on the left, the pay on the stub.
    Clicking it rips the stub off, and the stub opens into the details (find.js).
--}}
@php
    $days = (int) today()->diffInDays($job->start_date, false);
    $starts = match (true) {
        $days < 0 => 'Already started',
        $days === 0 => 'Starts today',
        $days === 1 => 'Starts tomorrow',
        default => "Starts in {$days} days",
    };
    // Does a job this worker already has fall on these days?
    $clash = $busy->contains(fn ($taken) => $taken->overlaps($job));
    $amount = \Illuminate\Support\Str::replaceEnd('.00', '', number_format((float) $job->pay_rate, 2));
    $unit = ['hourly' => 'per hour', 'daily' => 'per day', 'fixed' => 'fixed pay'][$job->pay_type->value] ?? $job->pay_type->suffix();
@endphp

<article class="gc" data-job-card="{{ $job->id }}">
    <div class="gc-body">
        <div class="gc-top">
            <x-cat-tile :category="$job->category" size="sm" />
            <span class="gc-cat">{{ $job->category->label() }}</span>
            @if ($stage instanceof \App\Enums\ApplicationStage)
                <x-badge :status="$stage" />
            @elseif ($job->created_at->gt(now()->subDay()))
                <span class="gc-new">New</span>
            @endif
        </div>
        <h3 class="gc-h"><a href="{{ route('worker.jobs.show', $job) }}" class="gc-title" data-job-open>{{ $job->title }}</a></h3>
        <p class="gc-by">{{ $job->employer->displayName() }}</p>
        <ul class="gc-meta">
            <li><x-icon name="calendar" /><span>{{ $job->dateRangeLabel() }}</span></li>
            <li><x-icon name="pin" /><span>{{ $job->location->label() }}</span></li>
        </ul>
        <div class="gc-info">
            <span class="gc-soon">{{ $starts }}</span>
            @if (! $stage && $clash)
                <span class="gc-free is-busy"><x-icon name="alert" />You already have a job on these dates</span>
            @elseif (! $stage)
                <span class="gc-free"><x-icon name="check" />No schedule conflict</span>
            @endif
        </div>
    </div>
    <div class="gc-stub">
        <span @class(['gc-pay', 'is-long' => strlen($amount) > 5])><b>{{ config('gigs.currency') }} {{ $amount }}</b><span>{{ $unit }}</span></span>
        <span class="gc-go" aria-hidden="true"><x-icon name="arrow" /></span>
    </div>
</article>
