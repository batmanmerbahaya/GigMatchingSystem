{{--
    The average and the number of reviews, for example "4.5 / 5 (8 reviews)", or "New (2 reviews)"
    before 3 ratings (FBK-16, FBK-23). The number links to the reviews if the viewer may read them.
--}}
@props(['user', 'link' => true])

@php
    ['average' => $average, 'count' => $count] = $user->reviewSummary();
    $label = $count.' '.Str::plural('review', $count);
@endphp

<span {{ $attributes->merge(['class' => 'rating-summary']) }}>
    @if ($average !== null)
        <span class="stars" aria-hidden="true"><x-icon name="star" /></span>
        <span><strong>{{ number_format($average, 1) }}</strong> / 5</span>
    @else
        <strong>New</strong>
    @endif
    @if ($count > 0 && $link && auth()->user()?->can('viewReviews', $user))
        <a href="{{ route('reviews.index', $user) }}" class="rating-link" data-skeleton="list">({{ $label }})</a>
    @elseif ($count > 0)
        <span class="text-muted">({{ $label }})</span>
    @endif
</span>
