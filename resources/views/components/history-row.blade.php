{{--
    One job on a History page, the same for both roles. $other is the name of the other party. Without an
    application (nobody was hired) there is no job tracker, so the button opens the job details. The slot
    says how the job ended.
--}}
@props(['job', 'date', 'other' => null, 'application' => null])

@php
    $url = $application ? route('applications.show', $application) : route('employer.jobs.show', $job);
    $completed = (bool) $application?->isAt(App\Enums\ApplicationStage::Completed);
@endphp

<x-job-ticket :job="$job" :url="$url" :status="$application?->stage ?? $job->status" :level="4"
              :details="[$other ?? 'No Gig Worker hired', $job->location->label()]">
    <x-slot:note>
        {{ $slot }}
        @if ($application?->canBeReviewed())
            @if ($completed && ! $application->reviews->contains('reviewer_id', auth()->id()))
                <span class="h-why"><x-icon name="check-circle" />The job is Completed.</span>
            @endif
            @include('applications.partials.rated-lines')
        @endif
    </x-slot:note>

    <span><b>{{ $date?->format('j M Y') }}</b>{{ $completed ? 'Date completed' : 'Date ended' }}</span>
    <div class="post-acts">
        @if ($application)
            @include('applications.partials.rate-button')
        @endif
        <a href="{{ $url }}" class="btn btn-soft btn-sm" data-skeleton="detail">{{ $application ? 'Job tracker' : 'Job details' }}</a>
    </div>
</x-job-ticket>
