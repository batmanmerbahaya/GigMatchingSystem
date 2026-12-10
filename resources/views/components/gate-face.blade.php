{{--
    One side of the Log in / Sign up ticket: the green stub and the white part with the form.
    side: which side the stub is on. Sign up is printed on the back, so its stub is on the right.
--}}
@props(['name', 'line', 'title', 'path' => '', 'side' => 'left', 'active' => true, 'print' => null])

<section @class(['gate-face', 'is-active' => $active]) data-face="{{ $name }}" data-side="{{ $side }}" data-path="{{ $path }}"
         data-title="{{ $title }} — {{ config('app.name') }}" aria-label="{{ $title }}" @unless ($active) hidden @endunless>
    <div class="gate-sheet">
        <div class="gate-stub">
            <a href="{{ route('home') }}" class="stub-brand"><img src="{{ asset('images/logo-on-teal.svg') }}" alt="" width="44" height="44">{{ config('app.name') }}</a>
            <div class="stub-words">
                <svg class="stub-spark" viewBox="0 0 32 32" aria-hidden="true" focusable="false"><path d="M16 0Q17.9 14.1 32 16Q17.9 17.9 16 32Q14.1 17.9 0 16Q14.1 14.1 16 0Z" fill="#FBBF24"/></svg>
                <p class="stub-line">{{ $line }}</p>
            </div>
            {{ $print }}
        </div>
        <div class="gate-card">
            <div class="gate-fit">{{ $slot }}</div>
        </div>
    </div>
</section>
