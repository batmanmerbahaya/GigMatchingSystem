{{-- Opens the rating dialog on a History page (app.js). Without JavaScript it opens the tracker. Needs $application and $other. --}}
@can('review', $application)
    <a href="{{ route('applications.show', $application) }}#feedback" class="btn btn-outline btn-sm"
       data-rate="{{ route('reviews.store', $application) }}" data-rate-name="{{ $other }}">
        <x-icon name="star" />Rate
    </a>
@endcan
