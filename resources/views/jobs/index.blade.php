@extends('layouts.app')

@section('title', 'Find Jobs')
@section('page-title', 'Find your next job')
@section('page-subtitle', 'Short jobs of up to '.config('gigs.max_job_days').' days. Select a category or search by keyword.')

@section('head')
    <script src="{{ asset('js/find.js') }}?v={{ filemtime(public_path('js/find.js')) }}" defer></script>
@endsection

@section('yours')
    @include('partials.yours')
@endsection

@section('content')
    @php
        use Illuminate\Support\Arr;
        use Illuminate\Support\Carbon;

        $activeCategory = $filters['category'] ?? null;
        $moreKeys = ['pay_type', 'state', 'location_id', 'pay_min', 'pay_max', 'date_from', 'date_to'];
        $payMin = filled($filters['pay_min'] ?? null) ? (float) $filters['pay_min'] : null;
        $payMax = filled($filters['pay_max'] ?? null) ? (float) $filters['pay_max'] : null;
        $payInRange = $payAmounts->filter(fn ($amount) => ($payMin === null || $amount >= $payMin) && ($payMax === null || $amount <= $payMax))->count();
        $moreOpen = collect($moreKeys)->contains(fn ($key) => filled($filters[$key] ?? null)) || $errors->hasAny($moreKeys);
        $set = array_filter(Arr::except($filters, ['page']), fn ($value) => filled($value));
        $countLabel = fn (int $count) => $count.' open '.Str::plural('job', $count);
        // A link to this search without some of its parts. It starts again from page 1.
        $without = fn (string ...$keys) => route('worker.jobs.index', Arr::except($set, $keys));

        $number = fn (float $amount) => Str::replaceEnd('.00', '', number_format($amount, 2));
        $day = fn (string $date) => Carbon::parse($date)->format('j M');
        $from = $filters['date_from'] ?? null;
        $to = $filters['date_to'] ?? null;
        $whereText = filled($filters['location_id'] ?? null)
            ? $locations->flatten()->firstWhere('id', (int) $filters['location_id'])?->district
            : ($filters['state'] ?? null);
        $whenText = match (true) {
            filled($from) && filled($to) => $from === $to ? $day($from) : $day($from).' to '.$day($to),
            filled($from) => 'From '.$day($from),
            filled($to) => 'Until '.$day($to),
            default => null,
        };
        $payWords = $payType ? strtolower($payType->shortLabel()) : '';
        $payText = match (true) {
            $payMin !== null && $payMax !== null => 'RM '.$number($payMin).' to '.$number($payMax).' '.$payWords,
            $payMin !== null => 'RM '.$number($payMin).'+ '.$payWords,
            $payMax !== null => 'Up to RM '.$number($payMax).' '.$payWords,
            default => $payType?->shortLabel(),
        };
        $chips = array_filter([
            'q' => filled($filters['q'] ?? null) ? ['“'.$filters['q'].'”', $without('q')] : null,
            'category' => $activeCategory ? [\App\Enums\JobCategory::from($activeCategory)->label(), $without('category')] : null,
            'where' => filled($whereText) ? [$whereText, $without('state', 'location_id')] : null,
            'when' => $whenText ? [$whenText, $without('date_from', 'date_to')] : null,
            'pay' => filled($payText) ? [trim($payText), $without('pay_type', 'pay_min', 'pay_max')] : null,
        ]);
    @endphp

    {{--
        UC01 Search Job: keyword, faceted filters and sort, as four tickets. Where, When and Pay open panels (find.js)
        that fill in the plain boxes under "More filters"; without JavaScript those boxes are used directly.
    --}}
    <form method="GET" action="{{ route('worker.jobs.index') }}" class="find" id="job-search" role="search" data-job-search
          data-today="{{ today()->toDateString() }}">
        @if ($activeCategory)
            <input type="hidden" name="category" value="{{ $activeCategory }}">
        @endif

        <button type="button" class="fd-back" data-find-back tabindex="-1" aria-label="Close" hidden></button>

        <div class="fd-shade">
            <div class="fd-bar">
                <label class="fd-seg fd-q">
                    <x-icon name="search" />
                    <span>What</span>
                    <input id="q" name="q" type="search" maxlength="100" placeholder="Barista, poster, tutor" aria-label="Keyword"
                           autocomplete="off" value="{{ $filters['q'] ?? '' }}">
                </label>
                @foreach ([['where', 'Where', $whereText, 'Anywhere'], ['when', 'When', $whenText, 'Any dates'], ['pay', 'Pay', $payText, 'Any pay']] as [$key, $label, $text, $none])
                    <button type="button" @class(['fd-seg', 'fd-'.$key, 'is-set' => filled($text)]) data-find-open="{{ $key }}" data-none="{{ $none }}"
                            aria-expanded="false" aria-haspopup="dialog"><span>{{ $label }}</span><b>{{ filled($text) ? trim($text) : $none }}</b></button>
                @endforeach
                <button type="submit" class="fd-go">Search</button>
            </div>
        </div>

        {{-- Category facet: one straight row of icons. Counts are kept in the tooltip and for screen readers. --}}
        <nav class="fd-cats" aria-label="Category" data-cat-row>
            <a href="{{ $without('category') }}" class="fd-cat" data-job-nav @if (! $activeCategory) aria-current="true" @endif
               title="{{ $countLabel((int) $categoryCounts->sum()) }}">
                <span class="tile t-all" aria-hidden="true"><x-icon name="grid" /></span>
                <span>All jobs</span>
                <span class="visually-hidden">, {{ $countLabel((int) $categoryCounts->sum()) }}</span>
            </a>
            @foreach ($categories as $category)
                @php $count = (int) ($categoryCounts[$category->value] ?? 0); @endphp
                <a href="{{ route('worker.jobs.index', ['category' => $category->value] + $set) }}" class="fd-cat" data-job-nav
                   @if ($activeCategory === $category->value) aria-current="true" @endif title="{{ $countLabel($count) }}">
                    <x-cat-tile :category="$category" />
                    <span>{{ $category->label() }}</span>
                    <span class="visually-hidden">, {{ $countLabel($count) }}</span>
                </a>
            @endforeach
        </nav>

        <details class="more" data-find-plain @if ($moreOpen) open @endif>
            <summary><x-icon name="sliders" />More filters <span>pay, state, district and dates</span></summary>

            {{--
                Pay facet. Hourly, daily and fixed pay can't be compared, so the range appears after a pay type
                is chosen. The slider's ends and dots come from the server; find.js draws them.
            --}}
            <div class="pay-filter" data-pay-filter
                 @if ($payRange)
                     data-floor="{{ $payRange['floor'] }}" data-ceil="{{ $payRange['ceil'] }}" data-step="{{ $payRange['step'] }}"
                     data-amounts="{{ $payAmounts->values()->toJson() }}"
                 @endif>
                <div class="pay-filter-head">
                    <span class="form-label pay-label" id="pay-label">Pay</span>
                    <div class="seg seg-radio" role="radiogroup" aria-labelledby="pay-label"
                         title="Hourly, daily and fixed pay cannot be compared directly, so select one to set a range">
                        <input type="radio" class="visually-hidden" id="pay-type-any" name="pay_type" value="" @checked(! $payType)>
                        <label for="pay-type-any">Any</label>
                        @foreach ($payTypes as $type)
                            <input type="radio" class="visually-hidden" id="pay-type-{{ $type->value }}" name="pay_type" value="{{ $type->value }}"
                                   @checked($payType === $type)>
                            <label for="pay-type-{{ $type->value }}">{{ $type->shortLabel() }}</label>
                        @endforeach
                    </div>
                    <span class="pay-count" aria-live="polite">
                        @if ($payType)
                            {{ $payInRange }} {{ Str::plural('job', $payInRange) }} in this range
                        @else
                            Select a pay type to set a range
                        @endif
                    </span>
                </div>

                <div class="pay-row">
                    <label class="pay-box" for="pay_min">
                        <span class="pay-box-rm">{{ config('gigs.currency') }}</span>
                        <input id="pay_min" name="pay_min" type="number" step="0.01" min="0" inputmode="decimal"
                               aria-label="Minimum pay in {{ config('gigs.currency') }}" value="{{ $filters['pay_min'] ?? '' }}">
                    </label>
                    <label class="pay-box" for="pay_max">
                        <span class="pay-box-rm">{{ config('gigs.currency') }}</span>
                        <input id="pay_max" name="pay_max" type="number" step="0.01" min="0" inputmode="decimal"
                               aria-label="Maximum pay in {{ config('gigs.currency') }}" value="{{ $filters['pay_max'] ?? '' }}">
                    </label>
                </div>
            </div>

            <div class="more-grid">
                <div class="form-group">
                    <label for="state" class="form-label">State</label>
                    <select id="state" name="state" class="form-select">
                        <option value="">All states</option>
                        @foreach ($locations->keys() as $state)
                            <option value="{{ $state }}" @selected(($filters['state'] ?? '') === $state)>{{ $state }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="form-group">
                    <label for="location_id" class="form-label">District</label>
                    <select id="location_id" name="location_id" class="form-select">
                        <option value="">All districts</option>
                        @foreach ($locations as $state => $districts)
                            <optgroup label="{{ $state }}" data-state="{{ $state }}">
                                @foreach ($districts as $location)
                                    <option value="{{ $location->id }}" @selected((int) ($filters['location_id'] ?? 0) === $location->id)>
                                        {{ $location->district }}
                                    </option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                </div>

                <div class="form-group">
                    <label for="date_from" class="form-label">Available from</label>
                    <input id="date_from" name="date_from" type="date" class="form-input"
                           value="{{ $filters['date_from'] ?? '' }}">
                </div>

                <div class="form-group">
                    <label for="date_to" class="form-label">Available until</label>
                    <input id="date_to" name="date_to" type="date" class="form-input"
                           value="{{ $filters['date_to'] ?? '' }}">
                </div>
            </div>
            <div class="more-actions">
                <a href="{{ route('worker.jobs.index') }}" class="btn btn-outline btn-sm" data-job-nav>Clear filters</a>
                <button type="submit" class="btn btn-primary btn-sm">Apply filters</button>
            </div>
        </details>

        <div class="fd-panels" data-find-panels></div>
    </form>

    @include('jobs.partials.find-panels')

    {{-- Everything below is swapped in place when the filters change (find.js). --}}
    <div class="stack" data-results-region>
        @if ($errors->any())
            <div class="alert alert-error" role="alert">{{ $errors->first() }}</div>
        @endif

        <div class="fd-head">
            <h2>Open jobs <small class="results-count" aria-live="polite">{{ $jobs->total() }} {{ Str::plural('job', $jobs->total()) }} found</small></h2>
            <div class="fd-chips">
                @foreach ($chips as [$text, $url])
                    <a href="{{ $url }}" class="fd-chip" data-job-nav aria-label="Remove {{ $text }}">{{ $text }}<x-icon name="x" /></a>
                @endforeach
                @if (count($chips) > 1)
                    <a href="{{ route('worker.jobs.index', Arr::only($set, ['sort'])) }}" class="fd-clear" data-job-nav>Clear all</a>
                @endif
            </div>
            @php
                $sortNow = $filters['sort'] ?? 'newest';
                $sortLook = [
                    'newest' => ['sparkles', 'Newest', 'Just posted at the top'],
                    'pay_high' => ['trend-up', 'Highest pay', 'Most RM at the top'],
                    'pay_low' => ['trend-down', 'Lowest pay', 'Least RM at the top'],
                    'earliest' => ['calendar', 'Soonest', 'Starts soonest at the top'],
                ];
            @endphp
            {{--
                Sort. Computers and tablets: all four choices in a row. Phones: a small ticket whose list slides up
                from the bottom. Both set the plain list below and search again (find.js). Without JavaScript the
                plain list is shown, and the Search button applies it.
            --}}
            <div class="fd-sort">
                <label class="so-plain"><span>Sort</span>
                    <select id="sort" name="sort" form="job-search" data-find-sort aria-label="Sort by">
                        @foreach ($sorts as $value => $label)
                            <option value="{{ $value }}" @selected($sortNow === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>

                <div class="so-row" role="radiogroup" aria-label="Sort jobs by">
                    @foreach ($sorts as $value => $label)
                        <button type="button" role="radio" class="so-pick" data-sort-pick="{{ $value }}" title="{{ $label }}"
                                aria-checked="{{ $sortNow === $value ? 'true' : 'false' }}" tabindex="{{ $sortNow === $value ? '0' : '-1' }}">
                            <x-icon :name="$sortLook[$value][0]" /><span>{{ $sortLook[$value][1] }}</span>
                        </button>
                    @endforeach
                </div>

                <div class="so-tk">
                    {{-- The shadow sits on a wrapper: the ticket's notched edge would cut it off. --}}
                    <span class="so-shade"><button type="button" class="so-btn" data-sort-open aria-haspopup="listbox" aria-expanded="false" aria-controls="sort-list">
                        <span class="so-stub"><x-icon name="sort" /></span>
                        <span class="so-val"><small>Sort by</small><b>{{ $sorts[$sortNow] }}</b></span>
                        <x-icon name="chevron" class="so-chev" />
                    </button></span>
                    <button type="button" class="so-back" data-sort-back tabindex="-1" aria-label="Close" hidden></button>
                    <div class="so-panel" id="sort-list" role="listbox" aria-label="Sort jobs by" tabindex="-1" data-sort-list hidden>
                        <p class="so-head">Sort jobs by</p>
                        @foreach ($sorts as $value => $label)
                            <button type="button" role="option" class="so-opt" data-sort-pick="{{ $value }}" aria-selected="{{ $sortNow === $value ? 'true' : 'false' }}">
                                <span class="so-tile"><x-icon :name="$sortLook[$value][0]" /></span>
                                <span class="so-words"><b>{{ $label }}</b><small>{{ $sortLook[$value][2] }}</small></span>
                                <x-icon name="check" class="so-tick" />
                            </button>
                        @endforeach
                        @unless ($payType)
                            <p class="so-tip"><x-icon name="info" /><span>Per hour, per day and fixed pay are mixed here. Choose a pay type under <b>Pay</b> to compare like with like.</span></p>
                        @endunless
                    </div>
                </div>
            </div>
        </div>

        <div class="fd-split" data-split>
            <div class="list-pane" data-list-pane>
                @if ($jobs->isEmpty())
                    <div class="empty-state">
                        <span class="tile t-all" aria-hidden="true"><x-icon name="search" /></span>
                        <h3 class="empty-state-title">No open jobs match your search</h3>
                        <p class="empty-state-text">New jobs are posted regularly. Try another category, a wider date range or fewer filters.</p>
                        <a href="{{ route('worker.jobs.index') }}" class="btn btn-outline btn-sm" data-job-nav>Show all jobs</a>
                    </div>
                @else
                    <div class="gcs" data-results>
                        @foreach ($jobs as $job)
                            @include('jobs.partials.card', ['stage' => $myStages[$job->id] ?? null])
                        @endforeach
                    </div>

                    {{ $jobs->links() }}
                @endif
            </div>

            {{-- A job's stub rips off and opens into its details here. --}}
            <aside class="rip" data-detail-pane hidden aria-label="Job details">
                <div class="rip-pane">
                    <div class="rip-bar">
                        <b>Job details</b>
                        <button type="button" class="rip-x" data-pane-close aria-label="Close job details"><x-icon name="x" /></button>
                    </div>
                    <div class="rip-body" data-pane-body></div>
                </div>
            </aside>
            <template id="rip-failed">
                <div class="rip-failed" role="alert">
                    <p>The job details could not be loaded. Check your internet connection and try again.</p>
                    <button type="button" class="btn btn-outline btn-sm" data-pane-retry>Try again</button>
                </div>
            </template>
        </div>
    </div>
@endsection
