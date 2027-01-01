@extends('layouts.app')

@section('title', $job->title)
@section('page-title', 'Posted Job')
@section('back')
    <x-back-link :ended="$job->status === \App\Enums\JobStatus::Closed" />
@endsection

@if ($job->status === \App\Enums\JobStatus::Closed)
    @section('list', 'employer.history')
@endif

@section('content')
    <div class="stack">
        @if ($job->hasEnded() && $job->status === \App\Enums\JobStatus::Open)
            <div class="alert alert-warning" role="status">
                The end date of this job has passed and no applicant was accepted. It no longer appears in search
                and closes automatically. Post a new job if you still need a Gig Worker.
            </div>
        @endif

        {{-- UC09 View Posted Job --}}
        <div class="panel">
            <div class="panel-header">
                <div class="title-cell">
                    <x-cat-tile :category="$job->category" />
                    <div class="title-cell-text">
                        <h2 class="detail-title">{{ $job->title }}</h2>
                        <p class="gig-card-category">{{ $job->category->label() }}</p>
                    </div>
                </div>
                <x-badge :status="$job->status" />
            </div>
            <div class="panel-body">
                @include('jobs.partials.details', ['job' => $job])

                @if ($job->close_reason)
                    <p class="tracker-ended text-prewrap"><strong>Reason for closing:</strong> {{ $job->closeReasonText() ?? $job->close_reason->label() }}</p>
                @endif

                <div class="form-actions">
                    @can('update', $job)
                        <a href="{{ route('employer.jobs.edit', $job) }}" class="btn btn-outline">Edit job</a>
                    @elseif ($job->isOpen())
                        <span class="text-muted text-small">Editing is locked because someone has applied. Close the job and post a new one to change it.</span>
                    @endcan

                    {{-- UC11 Close Job --}}
                    @can('close', $job)
                        <x-reason-dialog :id="'close-'.$job->id" :action="route('employer.jobs.close', $job)"
                                         button="Close job" button-class="btn btn-danger" title="Close this job?"
                                         text="Pending applications will be cancelled. This cannot be undone."
                                         :reasons="\App\Enums\Reason::forClose()"
                                         reader="Only you and the pending applicants can read the reason. It is included in the email to them."
                                         ok="Yes, close job" />
                    @endcan
                    <a href="{{ route('employer.jobs.repost', $job) }}" class="btn btn-outline" data-skeleton="form">Post this job again</a>
                </div>
            </div>
        </div>

        @if ($contract)
            <div class="alert alert-info alert-with-action">
                <span>
                    You accepted <strong>{{ $contract->worker->name }}</strong>.
                    Stage: <x-badge :status="$contract->stage" />
                </span>
                <span class="inline-actions">
                    @include('applications.partials.cancel-job', ['application' => $contract])
                    <a href="{{ route('applications.show', $contract) }}" class="btn btn-primary btn-sm" data-skeleton="detail">Open job tracker</a>
                </span>
            </div>
        @endif

        {{-- UC12 Review Applicants --}}
        <div class="panel">
            <div class="panel-header">
                <div>
                    <h2 class="panel-title">Applicants</h2>
                    <p class="panel-subtitle">Accepting one applicant rejects the others automatically.</p>
                </div>
                <span class="section-count">{{ $applications->total() }}</span>
            </div>

            @if ($applications->isEmpty())
                <div class="panel-body">
                    <p class="text-muted">No one has applied yet.</p>
                </div>
            @else
                <div class="table-wrap table-flat">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Applicant</th>
                                <th>Rating</th>
                                <th>Message</th>
                                <th>Applied</th>
                                <th>Stage</th>
                                <th class="table-actions-col">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($applications as $application)
                                <tr>
                                    <td>
                                        <div class="title-cell">
                                            <x-avatar :user="$application->worker" />
                                            <div class="title-cell-text">
                                                <strong>{{ $application->worker->name }}</strong>
                                                @if (filled($application->worker->gigWorker?->bio))
                                                    <span class="text-muted text-small">{{ Str::limit($application->worker->gigWorker->bio, 120) }}</span>
                                                @endif
                                            </div>
                                        </div>
                                    </td>
                                    <td><x-rating :user="$application->worker" /></td>
                                    <td>
                                        @if (Str::length($application->message) > 160)
                                            <details class="long-text">
                                                <summary><span class="long-start">{{ Str::limit($application->message, 140, '…', true) }}</span> <b class="long-more">Read more</b><b class="long-less">Show less</b></summary>
                                                <p class="text-prewrap">{{ $application->message }}</p>
                                            </details>
                                        @else
                                            <span class="text-prewrap">{{ $application->message ?: '-' }}</span>
                                        @endif
                                    </td>
                                    <td>{{ $application->applied_at->format('j M Y') }}</td>
                                    <td>
                                        <x-badge :status="$application->stage" />
                                        @if ($application->end_reason && $application->end_reason !== \App\Enums\Reason::JobClosed)
                                            <p class="end-reason">{{ $application->endReasonText() ?? $application->end_reason->label() }}</p>
                                        @endif
                                    </td>
                                    <td class="table-actions">
                                        @can('accept', $application)
                                            <form method="POST" action="{{ route('employer.applications.accept', $application) }}"
                                                  data-confirm="Accept {{ $application->worker->name }}? All other applicants will be rejected."
                                                  data-confirm-ok="Yes, accept">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit" class="btn btn-primary btn-sm">Accept</button>
                                            </form>
                                        @endcan
                                        @can('reject', $application)
                                            @include('applications.partials.reject')
                                        @endcan
                                        @if ($application->isContract() || $application->wasCancelledAfterAcceptance())
                                            <a href="{{ route('applications.show', $application) }}" class="btn btn-outline btn-sm">Tracker</a>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        {{ $applications->links() }}
    </div>
@endsection
