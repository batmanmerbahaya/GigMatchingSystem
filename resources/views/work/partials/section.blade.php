{{--
    Finish job (UC06, UC13), the same for every category, from the start date.
    The Gig Worker may add a note and files. The Contract Entity may answer Not finished.
--}}
@php
    use App\Enums\ApplicationStage;

    $limits = config('gigs.submissions');
    $pending = $application->submissions->first(fn ($submission) => $submission->isPending());
    $canFinish = auth()->user()->can('finish', $application);
    $canReturn = $pending && auth()->user()->can('notFinished', $pending);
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
                  enctype="multipart/form-data" class="submit-work-form"
                  data-confirm="Finish this job? {{ $application->awaitsResponseFrom(auth()->user())
                      ? 'The job will be Completed. This cannot be undone.'
                      : 'The Contract Entity will be asked to respond.' }}"
                  data-confirm-ok="Yes, finish job">
                @csrf
                <div class="form-group">
                    <label for="note" class="form-label">Note <span class="form-hint">(optional)</span></label>
                    <textarea id="note" name="note" rows="3" maxlength="2000"
                              class="form-textarea @error('note') is-invalid @enderror"
                              placeholder="{{ $words->notePlaceholder() }}">{{ old('note') }}</textarea>
                    @error('note')
                        <p class="form-error">{{ $message }}</p>
                    @enderror
                </div>
                <div class="form-group">
                    <label for="files" class="form-label">{{ $words->filesLabel() }} <span class="form-hint">(optional)</span></label>
                    <input id="files" name="files[]" type="file" multiple class="form-input"
                           accept=".{{ implode(',.', $limits['extensions']) }}" data-max-files="{{ $limits['max_files'] }}">
                    <p class="form-hint">
                        {{ $words->filesHint() }}
                        {{ $limits['max_files'] }} files, {{ $limits['max_file_kb'] / 1024 }} MB each. PDF, Word, image or ZIP.
                    </p>
                    @error('files')
                        <p class="form-error">{{ $message }}</p>
                    @enderror
                    @foreach ($errors->get('files.*') as $messages)
                        @foreach ($messages as $message)
                            <p class="form-error">{{ $message }}</p>
                        @endforeach
                    @endforeach
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">Finish job</button>
                </div>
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
                        <form method="POST" action="{{ route('employer.submissions.not-finished', $pending) }}">
                            @csrf
                            @method('PATCH')
                            <div class="form-group">
                                <label for="not-finished-reason" class="form-label">Reason</label>
                                <select id="not-finished-reason" name="reason" required class="form-select @error('reason') is-invalid @enderror">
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
                                <label for="not-finished" class="form-label">What remains to be done?</label>
                                <textarea id="not-finished" name="comment" rows="3" maxlength="2000" required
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
        @elseif ($application->submissions->isEmpty())
            <p class="text-muted">No notes or files were added.</p>
        @endif

        @foreach ($application->submissions as $submission)
            @include('work.partials.submission', ['number' => $submissionNumbers[$submission->id]])
        @endforeach
    </div>
</section>
