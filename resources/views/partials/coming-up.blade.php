{{-- Coming up: one ticket per job, with the date on a green torn stub. Pale means it is not certain yet, and
    orange words mean that this user has to act. --}}
@php $shown = $comingUp->take(\App\Support\ComingUp::SHOWN); @endphp

<section class="coming" aria-label="Coming up">
    <div class="coming-head">
        <h2>Coming up</h2>
        @if ($comingUp->count() > $shown->count())
            <p>The next {{ $shown->count() }} of {{ $comingUp->count() }}</p>
        @endif
    </div>

    <ul class="cu">
        @foreach ($shown as $item)
            <li @class(['is-wait' => ! $item['sure'], 'needs' => $item['needs']])>
                <a href="{{ $item['url'] }}" class="cu-in" data-skeleton="detail">
                    <span class="cu-date">{{ $item['today'] ? 'Today' : $item['date']->format('D') }}<b>{{ $item['date']->format('j') }}</b>{{ $item['date']->format('M') }}</span>
                    <span class="cu-body">
                        <x-cat-tile :category="$item['job']->category" />
                        <span class="cu-title" title="{{ $item['job']->title }}">{{ $item['job']->title }}</span>
                        <span class="cu-sub">{{ $item['job']->location->label() }} &middot; {{ $item['job']->payLabel() }}</span>
                        <span class="cu-when"><span>{{ $item['when'] }}</span><b>{{ $item['note'] }}</b></span>
                    </span>
                </a>
            </li>
        @endforeach
    </ul>
</section>
