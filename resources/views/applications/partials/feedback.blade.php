{{--
    UC19 Give Feedback: optional, once the job is Completed or was cancelled after acceptance, one
    rating per party. Both stay hidden until both are written or some days have passed (FBK-13).
--}}
@php
    $other = $otherParty->displayName();
    $visible = $application->reviewsAreVisible();
    $appearsAt = $application->reviewsAppearAt()?->format('j M Y, g:i A');
@endphp

<section class="panel" id="feedback">
    <div class="panel-header">
        <div>
            <h2 class="panel-title">Feedback</h2>
            <p class="panel-subtitle">
                Rating is optional and cannot be changed later. Both reviews stay hidden until both parties have written one,
                or until {{ config('gigs.review_hidden_days') }} days after the first. Other users can then read them.
                @if ($application->wasCancelledAfterAcceptance())
                    The job was cancelled, so the stars are not counted in the average.
                @endif
            </p>
        </div>
    </div>
    <div class="panel-body stack">
        @if ($theirReview && ! $visible)
            <div class="alert alert-info">{{ $other }} has written a review. It appears on {{ $appearsAt }}, or as soon as you have written yours.</div>
        @endif

        @if ($myReview)
            @include('reviews.partials.review', ['review' => $myReview, 'heading' => "Your rating of {$other}"])
            @unless ($visible)
                <p class="text-muted text-small">Only you can read this until {{ $appearsAt }}, or until {{ $other }} has written a review.</p>
            @endunless
        @else
            @can('review', $application)
                <form method="POST" action="{{ route('reviews.store', $application) }}">
                    @csrf
                    <div class="form-group">
                        <span class="form-label">Rate {{ $other }}</span>
                        @include('applications.partials.rate-input', ['idPrefix' => 'rating'])
                        @error('rating')
                            <p class="form-error">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="form-group">
                        <label for="review_text" class="form-label">Review <span class="form-hint">(optional)</span></label>
                        <textarea id="review_text" name="review_text" rows="3" maxlength="1000"
                                  class="form-textarea @error('review_text') is-invalid @enderror">{{ old('review_text') }}</textarea>
                        @error('review_text')
                            <p class="form-error">{{ $message }}</p>
                        @enderror
                    </div>
                    <button type="submit" class="btn btn-primary">Submit feedback</button>
                </form>
            @endcan
        @endif

        @if ($theirReview && $visible)
            @include('reviews.partials.review', ['review' => $theirReview, 'heading' => "{$other} rated you"])
        @elseif (! $theirReview)
            <p class="text-muted text-small">{{ $other }} {{ $visible ? 'has not given their side.' : 'has not rated you yet.' }}</p>
        @endif
    </div>
</section>
