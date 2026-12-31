{{--
    Submit files (UC06): the Gig Worker's drafts and finished work, any number of times from the
    start date until they click Finish job. The Contract Entity does not have to respond.
--}}
<section class="panel" id="files">
    <div class="panel-header">
        <div>
            <h2 class="panel-title">{{ $words->filesLabel() }}</h2>
            <p class="panel-subtitle">
                {{ $isWorker
                    ? 'Share a draft or your finished work. The Contract Entity does not have to respond until you click Finish job.'
                    : 'Drafts and finished work from the Gig Worker. You do not have to respond until the Gig Worker clicks Finish job.' }}
            </p>
        </div>
    </div>
    <div class="panel-body stack">
        @can('submitFiles', $application)
            @php $limits = config('gigs.submissions'); @endphp
            <form method="POST" action="{{ route('worker.applications.files', $application) }}"
                  enctype="multipart/form-data" class="submit-work-form">
                @csrf
                <div class="form-group">
                    <label for="files-input" class="form-label">{{ $words->filesLabel() }}</label>
                    <input id="files-input" name="files[]" type="file" multiple required class="form-input"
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
                <div class="form-group">
                    <label for="note" class="form-label">Note <span class="form-hint">(optional)</span></label>
                    <textarea id="note" name="note" rows="3" maxlength="2000"
                              class="form-textarea @error('note') is-invalid @enderror"
                              placeholder="{{ $words->notePlaceholder() }}">{{ old('note') }}</textarea>
                    @error('note')
                        <p class="form-error">{{ $message }}</p>
                    @enderror
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn btn-outline">Submit files</button>
                </div>
            </form>
        @elseif ($isWorker && $application->isAt(\App\Enums\ApplicationStage::Accepted) && ! $job->hasStarted())
            <p class="text-muted">You may submit files from {{ $job->start_date->format('j M Y') }}, when the job starts.</p>
        @elseif ($application->submissions->isEmpty())
            <p class="text-muted">No files have been submitted.</p>
        @endcan

        @foreach ($application->submissions as $submission)
            @include('work.partials.submission', ['number' => $submissionNumbers[$submission->id]])
        @endforeach
    </div>
</section>
