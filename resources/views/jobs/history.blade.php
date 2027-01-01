@extends('layouts.app')

@section('title', 'History')
@section('page-title', 'History')
@section('page-subtitle', 'Completed jobs and jobs that ended. You may rate the Gig Worker of a completed or cancelled job here.')

@section('content')
    <x-history route="employer.history" title="Past jobs" :show="$show" :ended-count="$endedCount" :records="$jobs">
        <x-slot:empty>Jobs appear here once they are Completed, you close them or their end date passes with nobody accepted.</x-slot:empty>

        @foreach ($jobs->groupBy(fn ($job) => $job->over_at->format('F Y')) as $name => $month)
            <h3 class="h-month">{{ $name }}</h3>
            <ul class="posts">
                @foreach ($month as $job)
                    @php $hired = $job->contract ?? $job->cancelledContract; @endphp

                    <x-history-row :job="$job" :application="$hired" :date="$job->over_at" :other="$hired?->worker->name">
                        @if ($job->contract === null)
                            <span class="h-why"><x-icon name="info" />{{ match (true) {
                                $hired !== null => 'You cancelled the job before its start date.',
                                $job->close_reason === App\Enums\Reason::EndDatePassed => 'The end date passed and no applicant was accepted.',
                                $job->close_reason !== null => 'You closed the job.',
                                default => 'The job was closed.',
                            } }}</span>
                            @if ($reason = $hired ? $hired->endReasonText() : $job->closeReasonText())
                                <span>Reason: {{ $reason }}</span>
                            @endif
                        @endif
                    </x-history-row>
                @endforeach
            </ul>
        @endforeach
    </x-history>
@endsection
