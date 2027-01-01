@extends('layouts.app')

@section('title', 'My Applications')
@section('page-title', 'My Applications')
@section('page-subtitle', 'Jobs you have applied for that are still in progress. Completed and ended ones move to History.')

@section('content')
    @php
        use App\Enums\ApplicationStage;
        use App\Enums\Turn;

        $flow = ApplicationStage::mainFlow();
        $tiles = [
            ['tone' => 'applied', 'icon' => 'clock', 'label' => 'Pending decision', 'count' => $stageCounts['applied'] ?? 0],
            ['tone' => 'accepted', 'icon' => 'briefcase', 'label' => 'In progress', 'count' => $stageCounts['accepted'] ?? 0],
            ['tone' => 'rating', 'icon' => 'info', 'label' => 'Awaiting your response', 'count' => $toRespond],
        ];
    @endphp

    <div class="sum-row">
        @foreach ($tiles as $tile)
            <div class="sum-tile">
                <span class="sum-ic s-{{ $tile['tone'] }}" aria-hidden="true"><x-icon :name="$tile['icon']" /></span>
                <div class="sum-text">
                    <b>{{ (int) $tile['count'] }}</b>
                    <span>{{ $tile['label'] }}</span>
                </div>
            </div>
        @endforeach
    </div>

    @if ($applications->isEmpty())
        <div class="empty-state">
            <span class="tile t-all" aria-hidden="true"><x-icon name="file" /></span>
            <h3 class="empty-state-title">No applications in progress</h3>
            <p class="empty-state-text">
                Jobs you apply for from Find Jobs appear here.
                Completed and ended applications are in History.
            </p>
            <a href="{{ route('worker.jobs.index') }}" class="btn btn-primary btn-sm" data-skeleton="jobs">Find jobs</a>
        </div>
    @else
        <ul class="posts">
            @foreach ($applications as $application)
                @php
                    $job = $application->job;
                    $step = array_search($application->stage, $flow, true) + 1;
                    $next = \App\Support\NextStep::forApplication($application, auth()->user());
                @endphp

                <x-job-ticket :job="$job" :url="route('applications.show', $application)" :status="$application->stage" :level="2"
                              :needs="in_array($next->turn, [Turn::Respond, Turn::NotFinished], true)"
                              :details="[$job->employer->displayName(), $job->location->label(), $job->dateRangeLabel(), 'Applied '.$application->applied_at->format('j M Y')]">
                    <x-slot:note><span class="h-why"><x-icon name="info" />{{ $next->text() }}</span></x-slot:note>

                    <span>
                        <b>Step {{ $step }} of {{ count($flow) }}</b>
                        <span class="steps-bar" aria-hidden="true">
                            @foreach ($flow as $index => $flowStage)
                                <i @class(['on' => $index < $step])></i>
                            @endforeach
                        </span>
                    </span>
                    <div class="post-acts">
                        @can('withdraw', $application)
                            @include('applications.partials.withdraw', ['button' => 'Withdraw', 'buttonClass' => 'btn btn-danger btn-sm'])
                        @endcan
                        <a href="{{ route('applications.show', $application) }}" class="btn btn-soft btn-sm" data-skeleton="detail">Open job tracker</a>
                    </div>
                </x-job-ticket>
            @endforeach
        </ul>

        {{ $applications->links() }}
    @endif
@endsection
