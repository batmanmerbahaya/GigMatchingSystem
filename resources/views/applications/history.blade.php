@extends('layouts.app')

@section('title', 'History')
@section('page-title', 'History')
@section('page-subtitle', 'Completed jobs and applications that ended. You may rate the Contract Entity of a completed or cancelled job here.')

@section('content')
    @php $lastMonth = null; @endphp

    <x-history route="worker.history" title="Past applications" :show="$show" :ended-count="$endedCount" :records="$applications">
        <x-slot:empty>Jobs appear here once they are Completed or the application ends.</x-slot:empty>

        @foreach ($applications as $application)
            @php $date = $application->ended_at ?? $application->completed_at ?? $application->applied_at; @endphp

            @if ($date?->format('F Y') !== $lastMonth)
                @php $lastMonth = $date?->format('F Y'); @endphp
                <h3 class="h-month">{{ $lastMonth }}</h3>
            @endif

            <x-history-row :job="$application->job" :application="$application" :date="$date" :other="$application->job->employer->displayName()">
                @if ($application->stage->isEarlyEnding())
                    <span class="h-why"><x-icon name="info" />{{ $application->isAt(App\Enums\ApplicationStage::Withdrawn) ? 'You withdrew this application.' : $application->whatEndedIt() }}</span>
                    @if ($reason = $application->endReasonText())
                        <span>Reason: {{ $reason }}</span>
                    @endif
                @endif
            </x-history-row>
        @endforeach
    </x-history>
@endsection
