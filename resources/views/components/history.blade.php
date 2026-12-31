{{--
    The History page of both roles: the rating, the filter and the list. The rows are <x-history-row>.
    Needs the route of the page, the chosen filter, the number that ended early and the paginated records.
--}}
@props(['route', 'show', 'endedCount', 'records', 'title'])

<div class="sum-row is-two">
    <div class="sum-tile">
        <span class="sum-ic s-rating" aria-hidden="true"><x-icon name="star" /></span>
        <div class="sum-text"><span>Your rating</span><x-rating :user="auth()->user()" /></div>
    </div>
    <div class="sum-tile">
        <span class="sum-ic s-ended" aria-hidden="true"><x-icon name="x-circle" /></span>
        <div class="sum-text"><b>{{ $endedCount }}</b><span>Ended early</span></div>
    </div>
</div>

<div class="panel h-panel">
    <div class="h-bar">
        <h2 class="h-bar-title">{{ $title }}</h2>
        <nav class="seg" aria-label="Show">
            @foreach (['all' => 'All', 'done' => 'Completed', 'ended' => 'Ended early'] as $key => $label)
                <a href="{{ route($route, $key === 'all' ? [] : ['show' => $key]) }}" data-skeleton="table"
                   @if ($show === $key) aria-current="true" @endif>{{ $label }}</a>
            @endforeach
        </nav>
    </div>

    @if ($records->isEmpty())
        <div class="empty-state">
            <span class="tile t-all" aria-hidden="true"><x-icon name="history" /></span>
            <h3 class="empty-state-title">No records yet</h3>
            <p class="empty-state-text">{{ $empty }}</p>
        </div>
    @else
        <div class="h-head" aria-hidden="true"><span></span><span>Job</span><span>Pay</span><span>Stage</span><span>Date</span><span></span></div>
        {{ $slot }}
    @endif
</div>

{{ $records->links() }}

@include('applications.partials.rate-dialog')
