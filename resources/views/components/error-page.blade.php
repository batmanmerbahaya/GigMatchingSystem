{{--
    One error page, used by every file in views/errors. It must also work when the database or the session does
    not, so it never asks who is logged in. $retry adds a button back to the page the person came from.
--}}
@props(['code', 'title', 'retry' => null])

@php
    $from = (string) request()->headers->get('referer');
    $back = $retry && str_starts_with($from, request()->getSchemeAndHttpHost().'/') ? $from : null;
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} — {{ config('app.name') }}</title>
    @include('partials.head-icons')
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/tickets.css') }}?v={{ filemtime(public_path('css/tickets.css')) }}">
</head>
<body class="app-body">
    <header class="topnav">
        <div class="topnav-inner">
            <a href="{{ url('/') }}" class="brand" aria-label="{{ config('app.name') }}">
                <x-logo />
                <span class="brand-name">{{ config('app.name') }}</span>
            </a>
        </div>
    </header>

    <main class="page-content">
        <div class="tear is-strip" aria-hidden="true"></div>
        <div class="oops">
            <div class="oops-stub"><span>{{ $code }}</span></div>
            <div class="oops-main">
                <h1>{{ $title }}</h1>
                <p>{{ $slot }}</p>
                <div class="oops-acts">
                    @if ($back)
                        <a href="{{ $back }}" class="btn btn-primary">{{ $retry }}</a>
                    @endif
                    <a href="{{ url('/dashboard') }}" @class(['btn', $back ? 'btn-outline' : 'btn-primary'])>Back to the app</a>
                </div>
            </div>
        </div>
    </main>
</body>
</html>
