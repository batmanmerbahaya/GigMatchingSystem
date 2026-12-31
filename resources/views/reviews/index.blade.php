@extends('layouts.app')

@section('title', 'Reviews of '.$user->displayName())
@section('page-title', 'Reviews')
@section('page-subtitle', 'Both parties of a job are shown together, newest first.')

@section('content')
    <div class="stack">
        <div class="panel">
            <div class="panel-body profile-summary">
                <div class="poster-row">
                    <x-avatar :user="$user" size="md" />
                    <div class="poster-text">
                        <b>{{ $user->displayName() }}</b>
                        <span>{{ $user->role->label() }}</span>
                    </div>
                </div>
                <x-rating :user="$user" :link="false" />
            </div>
        </div>

        @forelse ($reviews as $review)
            @php
                $application = $review->application;
                $ownSide = $application->reviews->firstWhere('reviewer_id', $user->id);
            @endphp
            <article class="panel">
                <div class="panel-header">
                    <div>
                        <h2 class="panel-title">{{ $application->job->title }}</h2>
                        <p class="panel-subtitle">{{ $application->job->dateRangeLabel() }}</p>
                    </div>
                    <x-badge :status="$application->stage" />
                </div>
                <div class="panel-body stack">
                    @if ($application->wasCancelledAfterAcceptance())
                        <p class="text-muted text-small">The job was cancelled before it started, so the stars are not counted in the average.</p>
                    @endif
                    @include('reviews.partials.review', ['review' => $review, 'heading' => $review->reviewer->displayName()])
                    @if ($ownSide)
                        @include('reviews.partials.review', ['review' => $ownSide, 'heading' => $user->displayName()])
                    @else
                        <p class="text-muted text-small">{{ $user->displayName() }} has not given their side.</p>
                    @endif
                </div>
            </article>
        @empty
            <div class="empty-state">
                <span class="tile t-all" aria-hidden="true"><x-icon name="star" /></span>
                <h2 class="empty-state-title">No reviews yet</h2>
                <p class="empty-state-text">A review appears once both parties have written one, or {{ config('gigs.review_hidden_days') }} days after the first.</p>
            </div>
        @endforelse
    </div>

    {{ $reviews->links() }}
@endsection
