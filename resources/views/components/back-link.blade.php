{{-- From one job back to the list it is on, for the person who is logged in. --}}
@props(['ended' => false])

@php
    $worker = auth()->user()->isGigWorker();
    [$route, $name, $skeleton] = match (true) {
        $ended => [$worker ? 'worker.history' : 'employer.history', 'History', 'table'],
        $worker => ['worker.applications.index', 'My Applications', 'list'],
        default => ['employer.jobs.index', 'My Postings', 'posts'],
    };
@endphp

<a href="{{ route($route) }}" class="back-link" data-skeleton="{{ $skeleton }}"><x-icon name="arrow-left" />Back to {{ $name }}</a>
