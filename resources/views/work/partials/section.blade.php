{{--
    Finish job (UC06, UC13), the same for every category, from the start date. Only a click.
    The Contract Entity may answer Not finished. Each answer stays here with its reason and note.
--}}
@php
    use App\Enums\ApplicationStage;

    $canFinish = auth()->user()->can('finish', $application);
    $canReturn = auth()->user()->can('notFinished', $application);
@endphp

<section class="panel" id="work">
    <div class="panel-header">
        <div>
            <h2 class="panel-title">Finish job</h2>
            <p class="panel-subtitle">Finish job means that the job is over. The job is Completed once both parties have clicked it.</p>
        </div>
    </div>
    <div class="panel-body stack">

        @if ($canFinish && $isWorker)
            <form method="POST" action="{{ route('worker.applications.finish', $application) }}"
                  data-confirm="Finish this job? {{ $words->finishWarning($application->submissions->isNotEmpty()) }}{{ $application->awaitsResponseFrom(auth()->user())
                      ? 'The job will be Completed. This cannot be undone.'
                      : 'The Contract Entity will be asked to respond.' }}"
                  data-confirm-ok="Yes, finish job">
                @csrf
                <button type="submit" class="btn btn-primary">Finish job</button>
            </form>
        @elseif ($canFinish || $canReturn)
            <div class="submission-actions">
                @if ($canFinish)
                    <form method="POST" action="{{ route('employer.applications.finish', $application) }}"
                          data-confirm="Finish this job? {{ $application->awaitsResponseFrom(auth()->user())
                              ? 'The job will be Completed. This cannot be undone.'
                              : 'The Gig Worker will be asked to respond.' }}"
                          data-confirm-ok="Yes, finish job">
                        @csrf
                        @method('PATCH')
                        <button type="submit" class="btn btn-primary btn-sm">Finish job</button>
                    </form>
                @endif

                @if ($canReturn)
                    <details class="inline-details" @if ($errors->hasAny(['reason', 'comment'])) open @endif>
                        <summary class="btn btn-outline btn-sm">Not finished</summary>
                        <form method="POST" action="{{ route('employer.applications.not-finished', $application) }}">
                            @csrf
                            @method('PATCH')
                            <div class="form-group">
                                <label for="not-finished-reason" class="form-label">Reason</label>
                                <select id="not-finished-reason" name="reason" data-reason required class="form-select @error('reason') is-invalid @enderror">
                                    <option value="" disabled @selected(! old('reason'))>Choose a reason</option>
                                    @foreach (\App\Enums\Reason::forNotFinished() as $reason)
                                        <option value="{{ $reason->value }}" @selected(old('reason') === $reason->value)>{{ $reason->label() }}</option>
                                    @endforeach
                                </select>
                                @error('reason')
                                    <p class="form-error">{{ $message }}</p>
                                @enderror
                            </div>
                            <div class="form-group">
                                <label for="not-finished" class="form-label">What remains to be done? <span class="form-hint">(required for Other)</span></label>
                                <textarea id="not-finished" name="comment" rows="3" maxlength="2000" data-reason-note
                                          class="form-textarea @error('comment') is-invalid @enderror">{{ old('comment') }}</textarea>
                                @error('comment')
                                    <p class="form-error">{{ $message }}</p>
                                @enderror
                                <p class="form-hint">Only you and the Gig Worker can read the reason and this note. Both are included in the email to the Gig Worker.</p>
                            </div>
                            <button type="submit" class="btn btn-danger btn-sm">Submit as Not finished</button>
                        </form>
                    </details>
                @endif
            </div>
        @elseif ($application->isAt(ApplicationStage::Accepted) && ! $job->hasStarted())
            <p class="text-muted">The button appears on {{ $job->start_date->format('j M Y') }}, when the job starts.</p>
        @elseif ($application->isAt(ApplicationStage::Accepted))
            <p class="text-muted">You have clicked Finish job. Awaiting a response from {{ $otherParty->displayName() }}.</p>
        @else
            <p class="text-muted">The job is Completed.</p>
        @endif

        @foreach ($application->notFinishedNotes as $note)
            <div class="review-card">
                <p class="review-heading">{{ $isWorker ? $otherParty->displayName() : 'You' }} answered Not finished</p>
                <span class="text-muted text-small">{{ $note->created_at->format('j M Y, g:i A') }}</span>
                @if ($why = $note->returnReasonText())
                    <p class="detail-text">Reason: {{ $why }}</p>
                @endif
                @if (filled($note->body))
                    <p class="detail-text text-prewrap">{{ $note->body }}</p>
                @endif
            </div>
        @endforeach
    </div>
</section>
