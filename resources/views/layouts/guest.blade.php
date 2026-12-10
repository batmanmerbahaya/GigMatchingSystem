<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Welcome') — {{ config('app.name') }}</title>
    @include('partials.head-icons')
    <link rel="preload" href="{{ asset('fonts/plus-jakarta-sans-latin-wght-normal.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/gate.css') }}?v={{ filemtime(public_path('css/gate.css')) }}">
    <script src="{{ asset('js/app.js') }}?v={{ filemtime(public_path('js/app.js')) }}" defer></script>
    <script src="{{ asset('js/gate.js') }}?v={{ filemtime(public_path('js/gate.js')) }}" defer></script>
</head>
{{-- Log in, Sign up and the password pages are a job ticket. The light follows the time of day in Malaysia. --}}
<body class="auth-body" data-time="{{ \App\Support\DayPart::current() }}">
    <main class="auth-page">
        <div class="gate" data-gate data-show="@yield('show', 'plain')" data-home="{{ route('dashboard', absolute: false) }}">
            <div class="gate-flip">
                <div class="gate-shadow"></div>
                @yield('content')
            </div>
        </div>
    </main>
</body>
</html>
