{{-- The one next step available to the viewer at the current stage. --}}
@php
    use App\Enums\ApplicationStage;
@endphp

@can('withdraw', $application)
    <div class="alert alert-info alert-with-action">
        <span>Awaiting the Contract Entity's decision. You may withdraw until you are accepted.</span>
        <form method="POST" action="{{ route('worker.applications.withdraw', $application) }}"
              data-confirm="Withdraw this application? You cannot apply for the same job again."
              data-confirm-ok="Yes, withdraw" data-confirm-tone="danger">
            @csrf
            @method('PATCH')
            <button type="submit" class="btn btn-outline btn-sm">Withdraw application</button>
        </form>
    </div>
@endcan

@if (! $isWorker && $application->isAt(ApplicationStage::Applied))
    <div class="alert alert-info alert-with-action">
        @if ($job->isOpen())
            <span>This applicant is awaiting your decision.</span>
            <span class="inline-actions">
                <form method="POST" action="{{ route('employer.applications.accept', $application) }}"
                      data-confirm="Accept {{ $application->worker->name }}? All other applicants will be rejected."
                      data-confirm-ok="Yes, accept">
                    @csrf
                    @method('PATCH')
                    <button type="submit" class="btn btn-primary btn-sm">Accept</button>
                </form>
                <form method="POST" action="{{ route('employer.applications.reject', $application) }}"
                      data-confirm="Reject {{ $application->worker->name }}?"
                      data-confirm-ok="Yes, reject" data-confirm-tone="danger">
                    @csrf
                    @method('PATCH')
                    <button type="submit" class="btn btn-outline btn-sm">Reject</button>
                </form>
            </span>
        @elseif ($job->hasEnded())
            <span>The end date of this job has passed, so its applicants can no longer be accepted. The job closes automatically.</span>
        @else
            <span>This listing is hidden, so its applicants cannot be accepted. You may close the job.</span>
        @endif
    </div>
@endif

@if ($application->isAt(ApplicationStage::Accepted))
    @php
        $me = auth()->user();
        $completesAt = $application->autoCompletesAt()?->format('j M Y, g:i A');
    @endphp
    @if ($application->awaitsResponseFrom($me))
        <div class="alert alert-warning alert-with-action" role="status">
            <span>
                {{ $otherParty->displayName() }} has clicked Finish job. Please respond.
                If you do not respond by {{ $completesAt }}, the job is Completed automatically.
            </span>
            <a href="#work" class="btn btn-primary btn-sm">Respond</a>
        </div>
    @elseif ($application->awaitsOtherParty($me))
        <div class="alert alert-info">
            You clicked Finish job on {{ $application->finishedAt($me)->format('j M Y, g:i A') }}.
            Awaiting a response from {{ $otherParty->displayName() }}.
            If there is no response by {{ $completesAt }}, the job is Completed automatically.
        </div>
    @elseif ($isWorker && $application->wasNotFinished())
        <div class="alert alert-warning alert-with-action" role="status">
            <span>{{ $otherParty->displayName() }} has answered Not finished. Review the note, complete the remaining work, then click Finish job again.</span>
            <a href="#thread" class="btn btn-outline btn-sm">View note</a>
        </div>
    @elseif (! $job->hasStarted())
        <div class="alert alert-info alert-with-action">
            <span>
                The job starts on {{ $job->start_date->format('j M Y') }}. Both parties can click Finish job from that day.
                @if ($isWorker)
                    If you cannot come, please contact the Contract Entity, who can cancel the job before then.
                @else
                    You may cancel the job before then.
                @endif
            </span>
            @include('applications.partials.cancel-job')
        </div>
    @endif
@endif
