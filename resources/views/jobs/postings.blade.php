@extends('layouts.app')

@section('title', 'My Postings')
@section('page-title', 'My Postings')
@section('page-subtitle', 'Your open and in-progress listings. Closed jobs move to History.')

@section('yours')
    @include('partials.stub')
    @include('partials.coming-up')
@endsection

@section('content')
    <div class="section-header">
        <h2 class="section-title">Your active listings</h2>
        <a href="{{ route('employer.jobs.create') }}" class="btn btn-primary" data-skeleton="form"><x-icon name="plus" />Post a Job</a>
    </div>

    @if ($jobs->isEmpty())
        <div class="empty-state">
            <span class="tile t-all" aria-hidden="true"><x-icon name="briefcase" /></span>
            <h3 class="empty-state-title">No active listings</h3>
            <p class="empty-state-text">Jobs you post appear here. Closed jobs move to History.</p>
            <a href="{{ route('employer.jobs.create') }}" class="btn btn-primary btn-sm" data-skeleton="form">Post your first job</a>
        </div>
    @else
        <ul class="posts">
            @foreach ($jobs as $job)
                @php
                    $next = \App\Support\NextStep::forPosting($job, auth()->user());
                    $worker = $job->contract?->worker;
                @endphp
                <li @class(['post', 'needs' => $next->needsViewer()])>
                    <div class="post-main">
                        <x-cat-tile :category="$job->category" />
                        <div>
                            <h3 class="post-title"><a href="{{ route('employer.jobs.show', $job) }}" data-skeleton="detail">{{ $job->title }}</a></h3>
                            <div class="post-sub"><span>{{ $job->location->label() }}</span><span>{{ $job->dateRangeLabel() }}</span></div>
                        </div>
                        <div class="post-end"><x-pay :job="$job" /><x-badge :status="$job->status" /></div>
                    </div>
                    <div class="post-stub">
                        <span>
                            @if ($worker)
                                <b>{{ $worker->name }}</b>{{ match ($next->turn) {
                                    \App\Enums\Turn::Respond => 'clicked Finish job',
                                    \App\Enums\Turn::AwaitingResponse => 'has not responded yet',
                                    default => 'Gig Worker',
                                } }}
                            @elseif ($next->turn === \App\Enums\Turn::EndDatePassed)
                                <b>End date passed</b>closes automatically
                            @elseif ($job->waiting_count > 0)
                                <b>{{ $job->waiting_count }} pending</b>{{ Str::plural('applicant', $job->waiting_count) }}
                            @else
                                <b>No applicants</b>yet
                            @endif
                        </span>
                        <a href="{{ route('employer.jobs.show', $job) }}" class="btn btn-soft btn-sm" data-skeleton="detail" aria-label="Manage {{ $job->title }}">Manage</a>
                    </div>
                </li>
            @endforeach
        </ul>

        {{ $jobs->links() }}
    @endif
@endsection
