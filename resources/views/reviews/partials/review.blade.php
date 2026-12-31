{{-- One party's review. Needs $review and $heading. --}}
<div class="review-card">
    <p class="review-heading">{{ $heading }}</p>
    <x-stars :rating="$review->rating" />
    <span class="text-muted text-small">{{ $review->created_at->format('j M Y') }}</span>
    @if (filled($review->review_text))
        <p class="detail-text text-prewrap">{{ $review->review_text }}</p>
    @endif
</div>
