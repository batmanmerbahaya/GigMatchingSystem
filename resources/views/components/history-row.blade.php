{{--
    One job on a History page, the same for both roles. $other is the name of the other party. Without an
    application (nobody was hired) there is no job tracker, so the button opens the job details. The slot
    says how the job ended.
--}}
@props(['job', 'date', 'other' => null, 'application' => null])

<div class="h-row">
    <x-cat-tile :category="$job->category" />
    <div class="h-main">
        <span class="h-title">{{ $job->title }}</span>
        <span class="h-sub">{{ $other ?? 'No Gig Worker hired' }} &middot; {{ $job->location->label() }}</span>
        <div class="h-note">
            {{ $slot }}
            @if ($application?->canBeReviewed())
                @if ($application->isAt(App\Enums\ApplicationStage::Completed) && ! $application->reviews->contains('reviewer_id', auth()->id()))
                    <span class="h-why"><x-icon name="check-circle" />The job is Completed.</span>
                @endif
                @include('applications.partials.rated-lines')
            @endif
        </div>
    </div>
    <x-pay :job="$job" class="h-pay" />
    <x-badge :status="$application?->stage ?? $job->status" class="h-stage" />
    <span class="h-date">{{ $date?->format('j M Y') }}</span>
    <div class="h-actions">
        @if ($application)
            @include('applications.partials.rate-button')
            <a href="{{ route('applications.show', $application) }}" class="btn btn-soft btn-sm" data-skeleton="detail">Job tracker</a>
        @else
            <a href="{{ route('employer.jobs.show', $job) }}" class="btn btn-soft btn-sm" data-skeleton="detail">Job details</a>
        @endif
    </div>
</div>
