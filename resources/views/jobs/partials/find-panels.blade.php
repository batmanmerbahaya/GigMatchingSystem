{{-- The panels of the search. find.js copies them into the form and connects them to its plain boxes. --}}
@php
    $chev = fn (string $d) => '<svg class="i" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="'.$d.'"/></svg>';
@endphp

<template id="find-panels">
    <div class="fd-panel" data-panel="where" role="dialog" aria-label="Where" hidden>
        <h3>Where</h3>
        <div class="wh">
            <div class="wh-list" data-wh-state role="group" aria-label="State"></div>
            <div class="wh-list" data-wh-district role="group" aria-label="District"></div>
        </div>
        <div class="fd-foot"><button type="button" class="fd-clear" data-find-clear="where">Clear</button><button type="button" class="fd-show" data-find-show>Show jobs</button></div>
    </div>

    <div class="fd-panel" data-panel="when" role="dialog" aria-label="When" hidden>
        <h3>When</h3>
        <div class="wn-quick">
            <button type="button" data-quick="today" aria-pressed="false">Today</button>
            <button type="button" data-quick="weekend" aria-pressed="false">This weekend</button>
            <button type="button" data-quick="week" aria-pressed="false">Next 7 days</button>
        </div>
        <div class="wn-top">
            <button type="button" data-month="-1" aria-label="Previous month">{!! $chev('m15 18-6-6 6-6') !!}</button>
            <span data-month-name></span>
            <button type="button" data-month="1" aria-label="Next month">{!! $chev('m9 18 6-6-6-6') !!}</button>
        </div>
        <div class="wn-grid" data-days></div>
        <p class="wn-say" data-when-say aria-live="polite"></p>
        <div class="fd-foot"><button type="button" class="fd-clear" data-find-clear="when">Clear</button><button type="button" class="fd-show" data-find-show>Show jobs</button></div>
    </div>

    <div class="fd-panel" data-panel="pay" role="dialog" aria-label="Pay" hidden>
        <h3>Pay</h3>
        <div class="py-type" role="group" aria-label="Pay type">
            <button type="button" data-pay-kind="" aria-pressed="true">Any</button>
            @foreach ($payTypes as $type)
                <button type="button" data-pay-kind="{{ $type->value }}" aria-pressed="false">{{ $type->shortLabel() }}</button>
            @endforeach
        </div>
        <p class="py-tip" data-pay-tip>Hourly, daily and fixed pay cannot be compared, so select one to set a range.</p>
        <div class="py-range" data-pay-range hidden>
            <div class="pay-slider">
                <div class="pay-dots" data-dots aria-hidden="true"></div>
                <div class="dual">
                    <div class="dual-track"><span class="dual-fill" data-fill></span></div>
                    <input type="range" data-lo aria-label="Minimum pay">
                    <input type="range" data-hi aria-label="Maximum pay">
                </div>
            </div>
            <div class="py-boxes">
                <label class="pay-box"><span class="pay-box-rm">{{ config('gigs.currency') }}</span><input type="number" min="0" step="0.01" inputmode="decimal" data-box="min" aria-label="Minimum pay in {{ config('gigs.currency') }}"></label>
                <label class="pay-box"><span class="pay-box-rm">{{ config('gigs.currency') }}</span><input type="number" min="0" step="0.01" inputmode="decimal" data-box="max" aria-label="Maximum pay in {{ config('gigs.currency') }}"></label>
            </div>
        </div>
        <p class="py-say" data-pay-say aria-live="polite"></p>
        <div class="fd-foot"><button type="button" class="fd-clear" data-find-clear="pay">Clear</button><button type="button" class="fd-show" data-find-show>Show jobs</button></div>
    </div>
</template>

<template id="rip-skeleton">
    <div class="rip-sk">
        <i class="sk w-35"></i>
        <div><i class="sk sq"></i><span><i class="sk w-60"></i><i class="sk w-35"></i></span></div>
        <section><i class="sk box"></i><i class="sk box"></i><i class="sk box"></i><i class="sk box"></i></section>
        <i class="sk w-35"></i><i class="sk w-90"></i><i class="sk w-90"></i><i class="sk w-60"></i>
    </div>
</template>
