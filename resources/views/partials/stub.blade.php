{{--
    The green stub: the piece torn off the Sign up and Log in ticket, kept at the top of Find Jobs and My Postings.
    Every message lies in the same spot, so the arrows never move and the stub never changes size (tickets.js).
--}}
@php
    $user = auth()->user();
    $firstName = \Illuminate\Support\Str::before($user->name, ' ') ?: $user->name;
    $verified = $user->hasVerifiedEmail();
    $many = $upNext->count() > 1;
    $steps = count(\App\Enums\ApplicationStage::mainFlow());
@endphp

<section class="slip" aria-label="Up next" data-stub>
    <div class="slip-in">
        <svg class="slip-spark" viewBox="0 0 32 32" aria-hidden="true" focusable="false"><path d="M16 0Q17.9 14.1 32 16Q17.9 17.9 16 32Q14.1 17.9 0 16Q14.1 14.1 16 0Z" fill="#FBBF24"/></svg>

        <div class="slip-words">
            <h2 class="slip-title">{{ $verified || $user->created_at->lt(now()->subDay()) ? \App\Support\DayPart::greeting().', '.$firstName : 'Welcome, '.$user->name }}.</h2>

            <div class="slip-stack" aria-live="polite">
                @if (! $verified)
                    <p class="slip-text is-on">
                        Please open the verification link sent to your email address before you {{ $user->isGigWorker() ? 'apply for or report jobs' : 'post jobs' }}. You may browse the site in the meantime.
                    </p>
                @elseif ($upNext->isEmpty())
                    <p class="slip-text is-on">{{ $user->isGigWorker() ? 'There are no pending actions. Open jobs are listed below.' : 'There are no pending actions. New applicants will appear here.' }}</p>
                @else
                    @foreach ($upNext as $item)
                        <p @class(['slip-text', 'is-on' => $loop->first])><b>{{ $item['title'] }}:</b> {{ $item['text'] }}</p>
                    @endforeach
                @endif
            </div>

            @if ($many || $upNext->contains(fn ($item) => $item['step'] > 0))
                <div class="slip-more">
                    @if ($many)
                        <span class="slip-pager" data-stub-pager hidden>
                            <button type="button" data-stub-prev aria-label="Previous"><svg class="i" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m15 18-6-6 6-6"/></svg></button>
                            <span class="slip-count" data-stub-count>1 of {{ $upNext->count() }}</span>
                            <button type="button" data-stub-next aria-label="Next"><svg class="i" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m9 18 6-6-6-6"/></svg></button>
                        </span>
                    @endif
                    <span class="slip-stack">
                        @foreach ($upNext as $item)
                            <span @class(['slip-steps', 'is-on' => $loop->first])>
                                @if ($item['step'] > 0)
                                    <span class="slip-bars" aria-hidden="true">@for ($i = 1; $i <= $steps; $i++)<span @class(['on' => $i <= $item['step']])></span>@endfor</span>
                                    <span>Step {{ $item['step'] }} of {{ $steps }} &middot; {{ $item['label'] }}</span>
                                @endif
                            </span>
                        @endforeach
                    </span>
                </div>
            @endif
        </div>

        <div class="slip-act slip-stack">
            @if (! $verified)
                <form method="POST" action="{{ route('verification.send') }}" class="is-on">
                    @csrf
                    <button type="submit" class="btn btn-sm">Resend link</button>
                </form>
            @else
                @foreach ($upNext as $item)
                    <a href="{{ $item['url'] }}" @class(['btn', 'btn-sm', 'is-quiet' => ! $item['needs'], 'is-on' => $loop->first]) data-skeleton="detail">{{ $item['button'] }}</a>
                @endforeach
            @endif
        </div>

        <dl class="slip-print">
            <dt>Role</dt>
            <dd>{{ $user->role->label() }}</dd>
            <dt>Today</dt>
            <dd>{{ now()->format('j M Y') }}</dd>
        </dl>
    </div>
</section>
