@extends('layouts.app')

@section('title', 'Job Tracker')
@section('page-title', 'Job Tracker')
@section('back')
    {{-- The list this job is on: a job that has ended is in History. --}}
    @php $ended = $isWorker ? ! in_array($application->stage, \App\Enums\ApplicationStage::activeStages(), true) : $job->status === \App\Enums\JobStatus::Closed; @endphp
    <x-back-link :ended="$ended" />
@endsection
@if ($ended)
    @section('list', $isWorker ? 'worker.history' : 'employer.history')
@endif

@section('content')
    @php
        use App\Enums\ApplicationStage;
        $worker = $application->worker;
        $employer = $job->employer;
        // Hints for Submit files, by category.
        $words = \App\Support\WorkWording::for($job);
    @endphp

    <div class="stack">
        {{-- UC17 Track Job Progress --}}
        <div class="panel">
            <div class="panel-header">
                <div class="title-cell">
                    <x-cat-tile :category="$job->category" />
                    <div class="title-cell-text">
                        <h2 class="detail-title">{{ $job->title }}</h2>
                        <p class="panel-subtitle">
                            {{ $employer->displayName() }} &middot; {{ $job->dateRangeLabel() }} &middot; {{ $job->location->label() }}
                        </p>
                    </div>
                </div>
                <div class="panel-tags">
                    <x-pay :job="$job" />
                    <x-badge :status="$application->stage" />
                </div>
            </div>
            <div class="panel-body">
                @include('applications.partials.tracker')

                @if (filled($application->message))
                    <h3 class="detail-section-title">Message from {{ $worker->name }}</h3>
                    <p class="detail-text text-prewrap">{{ $application->message }}</p>
                @endif

                @unless ($isWorker)
                    <div class="form-actions">
                        <a href="{{ route('employer.jobs.show', $job) }}" class="btn btn-outline btn-sm" data-skeleton="detail">Job and applicants</a>
                    </div>
                @endunless
            </div>
        </div>

        {{-- Next step for whoever is viewing. --}}
        @include('applications.partials.actions')

        {{-- The Contract Entity wrote this and reads it on Posted Job. --}}
        @if ($isWorker)
            <div class="panel">
                <div class="panel-header"><h2 class="panel-title">About this job</h2></div>
                <div class="panel-body">
                    <p class="detail-text text-prewrap">{{ $job->description }}</p>
                </div>
            </div>
        @endif

        {{-- Both parties, with phones only after acceptance. --}}
        <div class="party-grid">
            <div class="panel">
                <div class="panel-body">
                    <p class="party-role">Gig Worker</p>
                    <div class="poster-row">
                        <x-avatar :user="$worker" size="md" />
                        <p class="party-name">{{ $worker->name }}</p>
                    </div>
                    <x-rating :user="$worker" />
                    @if ($application->isContract())
                        <p class="party-phone">Phone: {{ $worker->phone_number ?: 'Not provided' }}</p>
                    @endif
                    @if (filled($worker->gigWorker?->bio))
                        <p class="text-muted text-small text-prewrap">{{ $worker->gigWorker->bio }}</p>
                    @endif
                </div>
            </div>
            <div class="panel">
                <div class="panel-body">
                    <p class="party-role">Contract Entity</p>
                    <div class="poster-row">
                        <x-avatar :user="$employer" size="md" />
                        <p class="party-name">{{ $employer->displayName() }}</p>
                    </div>
                    @if ($employer->displayName() !== $employer->name)
                        <p class="text-muted text-small">Contact: {{ $employer->name }}</p>
                    @endif
                    <x-rating :user="$employer" />
                    @if ($application->isContract())
                        <p class="party-phone">Phone: {{ $employer->phone_number ?: 'Not provided' }}</p>
                    @endif
                </div>
            </div>
        </div>
        @unless ($application->isContract())
            <p class="text-muted text-small">
                {{ $application->wasCancelledAfterAcceptance()
                    ? 'Phone numbers are hidden because the job was cancelled.'
                    : 'Phone numbers are shown to both parties once the Gig Worker is accepted.' }}
            </p>
        @endunless

        {{-- Before the start date there is nothing to do here, and the message above says when there is. --}}
        @php $completed = $application->isAt(ApplicationStage::Completed); @endphp
        @if ($application->isContract() && ($completed || $job->hasStarted()))
            {{-- A Completed job keeps only what was written: the files, and any Not finished answers. --}}
            @includeUnless($completed && $application->submissions->isEmpty(), 'work.partials.files')
            @includeUnless($completed && $application->notFinishedAnswers->isEmpty(), 'work.partials.section')
        @endif

        @if ($application->canBeReviewed())
            @include('applications.partials.feedback')
        @endif
    </div>
@endsection
