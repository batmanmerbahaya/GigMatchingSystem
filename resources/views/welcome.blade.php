<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name') }}</title>
    @include('partials.head-icons')
    <link rel="preload" href="{{ asset('fonts/plus-jakarta-sans-latin-wght-normal.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/home.css') }}?v={{ filemtime(public_path('css/home.css')) }}">
    <script src="{{ asset('js/town.js') }}?v={{ filemtime(public_path('js/town.js')) }}" defer></script>
</head>
{{-- The town behind the homepage shows day, evening or night by Malaysia's clock. --}}
<body class="landing-body" data-time="{{ \App\Support\DayPart::current() }}">
    <header class="landing-header">
        <div class="landing-header-inner">
            <a href="{{ route('home') }}" class="landing-brand" aria-label="{{ config('app.name') }}, home">
                <x-logo />
                <span class="brand-name">{{ config('app.name') }}</span>
            </a>
            <nav class="landing-nav">
                @auth
                    <a href="{{ route('dashboard') }}" class="btn btn-primary btn-sm">Go to the app</a>
                @else
                    <a href="{{ route('login') }}" class="btn btn-outline btn-sm">Log in</a>
                    <a href="{{ route('register') }}" class="btn btn-primary btn-sm">Sign up</a>
                @endauth
            </nav>
        </div>
    </header>

    <div class="landing-stage">
        <div class="landing-scene" aria-hidden="true">
            <div class="town">@include('partials.town')</div>
        </div>
        <span class="landing-rider" aria-hidden="true"></span>

        <main class="landing-hero">
            <div class="landing-text">
                @if (session('status'))
                    <div class="alert alert-success" role="status">{{ session('status') }}</div>
                @endif

                @if ($openCount > 0)
                    <span class="landing-pill"><span class="new">New</span>{{ $openCount }} {{ Str::plural('job', $openCount) }} open across Malaysia</span>
                @endif
                <h1 class="landing-title">Short-term jobs, <span class="hl">all in one place.</span></h1>
                <p class="landing-subtitle">
                    One platform in place of scattered WhatsApp, Telegram and Facebook groups. Search the listings,
                    apply, track every stage of the job and keep your files in one place.
                </p>
                <div class="landing-actions">
                    <a href="{{ route('register') }}" class="btn btn-primary btn-lg">Create a free account</a>
                    <a href="{{ route('login') }}" class="btn btn-outline btn-lg">I already have an account</a>
                </div>
                <ul class="trust">
                    <li><x-icon name="check-circle" />Jobs of up to {{ config('gigs.max_job_days') }} days</li>
                    <li><x-icon name="check-circle" />Phone numbers stay private until you are accepted</li>
                    <li><x-icon name="check-circle" />Read reviews before you apply</li>
                </ul>
            </div>

            {{-- The three newest open jobs. Each card only overlaps the empty edge of the one above, so the pay is never covered. --}}
            @if ($sampleJobs->isNotEmpty())
                <div class="board" aria-hidden="true">
                    @foreach ($sampleJobs as $job)
                        <div class="gig">
                            <div class="gig-head">
                                <x-cat-tile :category="$job->category" />
                                <div class="gig-head-text">
                                    <span class="gig-title">{{ $job->title }}</span>
                                    <span class="gig-cat">{{ $job->category->label() }} &middot; {{ $job->location->label() }}</span>
                                </div>
                            </div>
                            <div class="gig-pay-row">
                                <x-pay :job="$job" />
                                @if ($job->created_at->gt(now()->subDay()))
                                    <span class="new">New</span>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </main>
    </div>

    <div class="landing-ground">
        {{--
            How it works: the road from the town carries on down the page, with a kilometre stone at each stop.
            One set of stops for both roles, with nothing to click: a visitor who is not logged in only reads this
            page, so the use cases need no extra actor for it.
        --}}
        <section class="landing-steps" aria-labelledby="steps-title">
            <div class="steps-map">
                <svg class="steps-road" viewBox="0 0 1200 760" aria-hidden="true" focusable="false">
                    <g fill="none">
                        @foreach (['rd-kerb', 'rd-bed', 'rd-dash'] as $part)
                            <path class="{{ $part }}" d="M600 {{ $part === 'rd-dash' ? 10 : -4 }} V14 C600 90 740 70 740 150 C740 240 460 230 460 310 C460 400 740 390 740 470 C740 560 460 540 460 625 C460 700 600 680 600 748 V764"/>
                        @endforeach
                    </g>
                </svg>

                <div class="steps-head">
                    <h2 id="steps-title">How it works</h2>
                    <p>Four stages for both parties, from posting a job to rating each other.</p>
                </div>

                @php
                    $stops = [
                        ['Post and find', 'Jobs of up to '.config('gigs.max_job_days').' days are posted, then found by category, place, pay and date.'],
                        ['Apply and choose', 'Gig Workers apply, and the Contract Entity accepts one of them.'],
                        ['Complete the work', 'The work is carried out, then both parties click Finish job.'],
                        ['Pay and rate', 'Payment is arranged directly between both parties, who may then rate each other.'],
                    ];
                @endphp
                <ol class="stops">
                    @foreach ($stops as $i => [$title, $text])
                        <li class="stop stop-{{ $i + 1 }}">
                            <span class="stone" aria-hidden="true">{{ $i + 1 }}</span>
                            <div><h3>{{ $title }}</h3><p>{{ $text }}</p></div>
                        </li>
                    @endforeach
                </ol>
            </div>
        </section>

        <div class="landing-after">
            <section class="landing-features" aria-label="What you can do">
                <div class="feature-card">
                    <span class="tile t-tutor" aria-hidden="true"><x-icon name="search" /></span>
                    <h2 class="feature-title">For Gig Workers</h2>
                    <p class="feature-text">Search jobs by keyword, category, location, pay and date. Apply, finish the job and get rated.</p>
                </div>
                <div class="feature-card">
                    <span class="tile t-other" aria-hidden="true"><x-icon name="briefcase" /></span>
                    <h2 class="feature-title">For Contract Entities</h2>
                    <p class="feature-text">Post a job of up to {{ config('gigs.max_job_days') }} days, choose one Gig Worker, finish the job together and rate each other.</p>
                </div>
                <div class="feature-card">
                    <span class="tile t-food" aria-hidden="true"><x-icon name="shield" /></span>
                    <h2 class="feature-title">Safety and trust</h2>
                    <p class="feature-text">Every account needs a verified email address before it can post or apply. Submitted files can be seen only by the two parties of the job.</p>
                </div>
            </section>
        </div>
    </div>

    <section class="landing-end" aria-labelledby="end-title">
        <div>
            <h2 id="end-title">Ready to get started?</h2>
            <a href="{{ auth()->check() ? route('dashboard') : route('register') }}" class="btn btn-lg end-btn">{{ auth()->check() ? 'Go to the app' : "Create a free account" }}</a>
        </div>
    </section>

    <footer class="landing-footer">
        <p>&copy; {{ date('Y') }} {{ config('app.name') }}</p>
    </footer>
</body>
</html>
