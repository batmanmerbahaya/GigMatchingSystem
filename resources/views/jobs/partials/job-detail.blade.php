{{--
    UC02 View Job Details, with Apply (UC03).
    Shown in the side panel of Find Jobs (find.js reads [data-job-detail]). There is no full page.
    Phone numbers are never shown here.
--}}
@php
    $employer = $job->employer;
@endphp

<article class="job-detail" data-job-detail>
    <div class="detail-hero">
        <x-cat-tile :category="$job->category" size="lg" />
        <div class="detail-hero-text">
            <h2 class="detail-title">{{ $job->title }}</h2>
            <span class="detail-sub">{{ $job->category->label() }} &middot; {{ $employer->displayName() }}</span>
        </div>
        <div class="panel-tags">
            <x-badge :status="$job->status" />
            @if ($job->created_at->gt(now()->subDay()))
                <span class="new">New</span>
            @endif
        </div>
    </div>

    <div class="detail-section">
        @include('jobs.partials.details', ['job' => $job])
    </div>

    <div class="detail-section poster-body">
        <span class="panel-label">Posted by</span>
        <div class="poster-row">
            <x-avatar :user="$employer" size="md" />
            <div class="poster-text">
                <b>{{ $employer->displayName() }}</b>
                <span>{{ $employer->contractEntity?->entity_type?->label() ?? 'Contract Entity' }}</span>
            </div>
        </div>
        <x-rating :user="$employer" />
        <div class="privacy"><x-icon name="shield" /><span>Phone numbers are shared only after you are accepted.</span></div>
    </div>

    {{-- UC03 Apply Job --}}
    <div class="detail-section" id="apply">
        @if ($application)
            <div class="alert alert-info alert-with-action">
                <span>
                    You applied on {{ $application->applied_at->format('j M Y') }}.
                    Current stage: <x-badge :status="$application->stage" />
                </span>
                <a href="{{ route('applications.show', $application) }}" class="btn btn-outline btn-sm" data-skeleton="detail">Open job tracker</a>
            </div>
        @elseif (! $job->isOpen())
            <p class="text-muted">This job is no longer open for applications.</p>
        @elseif (! auth()->user()->hasVerifiedEmail())
            <div class="alert alert-warning alert-with-action">
                <span>Verify your email address to apply for this job.</span>
                <form method="POST" action="{{ route('verification.send') }}">
                    @csrf
                    <button type="submit" class="btn btn-outline btn-sm">Resend link</button>
                </form>
            </div>
        @else
            <h3 class="detail-section-title">Interested in this job?</h3>
            @if ($clashes->isNotEmpty())
                <div class="alert alert-warning">
                    <span>
                        You already have a job on these dates:
                        {{ $clashes->map(fn ($taken) => $taken->title.' ('.$taken->dateRangeLabel().')')->join(', ', ' and ') }}.
                        You may still apply.
                    </span>
                </div>
            @endif
            <form method="POST" action="{{ route('worker.jobs.apply', $job) }}"
                  data-confirm="Apply for this job? You may withdraw until the Contract Entity accepts you."
                  data-confirm-ok="Yes, apply">
                @csrf
                <div class="form-group">
                    <label for="message" class="form-label">Message to the Contract Entity <span class="form-hint">(optional)</span></label>
                    <textarea id="message" name="message" rows="3" maxlength="1000"
                              class="form-textarea @error('message') is-invalid @enderror"
                              placeholder="Explain why you are suitable for this job.">{{ old('message') }}</textarea>
                    @error('message')
                        <p class="form-error">{{ $message }}</p>
                    @enderror
                </div>
                <div class="apply-actions">
                    <button type="submit" class="btn btn-primary">Apply for this job</button>
                </div>
            </form>
        @endif
    </div>
</article>
