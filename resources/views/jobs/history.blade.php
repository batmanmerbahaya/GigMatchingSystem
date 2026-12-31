@extends('layouts.app')

@section('title', 'History')
@section('page-title', 'History')
@section('page-subtitle', 'Jobs that were closed, passed their end date or were completed.')

@section('content')
    <div class="section-header">
        <h2 class="section-title">Closed jobs</h2>
    </div>

    @if ($jobs->isEmpty())
        <div class="empty-state">
            <span class="tile t-all" aria-hidden="true"><x-icon name="history" /></span>
            <h3 class="empty-state-title">No closed jobs yet</h3>
            <p class="empty-state-text">Jobs appear here after you close them, their end date passes with nobody accepted or they are Completed.</p>
        </div>
    @else
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Job</th>
                        <th>Dates</th>
                        <th>Pay</th>
                        <th>Gig Worker</th>
                        <th>Outcome</th>
                        <th class="table-actions-col">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($jobs as $job)
                        @php $hired = $job->contract ?? $job->cancelledContract; @endphp
                        <tr>
                            <td>
                                <div class="title-cell">
                                    <x-cat-tile :category="$job->category" size="sm" />
                                    <div class="title-cell-text">
                                        <strong>{{ $job->title }}</strong>
                                        <span class="text-muted text-small">{{ $job->location->label() }}</span>
                                    </div>
                                </div>
                            </td>
                            <td>{{ $job->dateRangeLabel() }}</td>
                            <td><x-pay :job="$job" /></td>
                            <td>{{ $hired?->worker->name ?? 'No Gig Worker hired' }}</td>
                            <td>
                                @if ($hired)
                                    <x-badge :status="$hired->stage" />
                                @else
                                    <x-badge :status="$job->status" />
                                @endif
                            </td>
                            <td class="table-actions">
                                @if ($hired)
                                    <a href="{{ route('applications.show', $hired) }}" class="btn btn-soft btn-sm" data-skeleton="detail">Job tracker</a>
                                @endif
                                <a href="{{ route('employer.jobs.show', $job) }}" class="btn btn-outline btn-sm" data-skeleton="detail">Details</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{ $jobs->links() }}
    @endif
@endsection
