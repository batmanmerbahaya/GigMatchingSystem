{{-- Who has rated whom, on a History page. A hidden review shows only its date (FBK-14). Needs $application and $other. --}}
@php
    $myReview = $application->reviews->firstWhere('reviewer_id', auth()->id());
    $theirReview = $application->reviews->first(fn ($review) => $review->reviewer_id !== auth()->id());
@endphp

@if ($myReview)
    <span class="h-rated">You rated {{ $other }} <x-stars :rating="$myReview->rating" /></span>
@endif
@if (! $theirReview)
    <span class="h-rated">{{ $other }} has not rated you yet.</span>
@elseif ($application->reviewsAreVisible())
    <span class="h-rated">{{ $other }} rated you <x-stars :rating="$theirReview->rating" /></span>
@else
    <span class="h-rated">{{ $other }} has written a review. It appears on {{ $application->reviewsAppearAt()->format('j M Y') }}, or once you have written yours.</span>
@endif
