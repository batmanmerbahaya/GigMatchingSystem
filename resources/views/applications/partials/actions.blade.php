{{-- The one next step available to the viewer at the current stage. --}}
@php
    use App\Enums\Turn;

    $me = auth()->user();
    $next = \App\Support\NextStep::forApplication($application, $me);
@endphp

@can('withdraw', $application)
    <div class="alert alert-info alert-with-action">
        <span>{{ $next->turn === Turn::EndDatePassed ? $next->text() : "Awaiting the Contract Entity's decision. You may withdraw until you are accepted." }}</span>
        @include('applications.partials.withdraw', ['button' => 'Withdraw application', 'buttonClass' => 'btn btn-outline btn-sm'])
    </div>
@endcan

@if (! $isWorker && in_array($next->turn, [Turn::Decision, Turn::EndDatePassed], true))
    <div class="alert alert-info alert-with-action">
        @if ($next->turn === Turn::Decision)
            <span>This applicant is awaiting your decision.</span>
            <span class="inline-actions">
                <form method="POST" action="{{ route('employer.applications.accept', $application) }}"
                      data-confirm="Accept {{ $application->worker->name }}? All other applicants will be rejected."
                      data-confirm-ok="Yes, accept">
                    @csrf
                    @method('PATCH')
                    <button type="submit" class="btn btn-primary btn-sm">Accept</button>
                </form>
                @include('applications.partials.reject')
            </span>
        @else
            <span>{{ $next->text() }}</span>
        @endif
    </div>
@endif

@php $completesAt = $application->autoCompletesLabel(); @endphp
@switch ($next->turn)
    @case (Turn::Respond)
        <div class="alert alert-warning alert-with-action" role="status">
            <span>
                {{ $otherParty->displayName() }} has clicked Finish job. Please respond.
                If you do not respond by {{ $completesAt }}, the job is Completed automatically.
            </span>
            <a href="#work" class="btn btn-primary btn-sm">Respond</a>
        </div>
        @break
    @case (Turn::AwaitingResponse)
        <div class="alert alert-info">
            You clicked Finish job on {{ $application->finishedAt($me)->format('j M Y, g:i A') }}.
            Awaiting a response from {{ $otherParty->displayName() }}.
            If there is no response by {{ $completesAt }}, the job is Completed automatically.
        </div>
        @break
    @case (Turn::NotFinished)
        <div class="alert alert-warning alert-with-action" role="status">
            <span>{{ $otherParty->displayName() }} has answered Not finished{{ ($why = $application->notFinishedAnswers->first()->reasonText()) ? ": {$why}" : '' }}. Complete the remaining work, then click Finish job again.</span>
            @if (filled($application->notFinishedAnswers->first()->note))
                <a href="#work" class="btn btn-outline btn-sm">View note</a>
            @endif
        </div>
        @break
    @case (Turn::NotStarted)
        <div class="alert alert-info alert-with-action">
            <span>
                The job starts on {{ $job->start_date->format('j M Y') }}.
                {{ $isWorker
                    ? 'From that day, you may submit files and click Finish job.'
                    : 'From that day, the Gig Worker may submit files, and both parties may click Finish job.' }}
                @if ($isWorker)
                    If you cannot come, please contact the Contract Entity, who can cancel the job before then.
                @else
                    You may cancel the job before then.
                @endif
            </span>
            @include('applications.partials.cancel-job')
        </div>
        @break
@endswitch
