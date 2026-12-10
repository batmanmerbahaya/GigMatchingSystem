@extends('layouts.guest')

@section('title', 'Forgot password')

@section('content')
    <x-gate-face name="forgot" title="Forgot password" line="Enter your email address to receive a reset link.">
        <h1 class="auth-title">Forgot your password?</h1>
        <p class="auth-subtitle">Enter your email address and we will send you a link to reset it.</p>

        @if (session('status'))
            <div class="alert alert-success" role="status">{{ session('status') }}</div>
        @endif

        <form method="POST" action="{{ route('password.email') }}" class="auth-form">
            @csrf
            <x-gate-field id="email" name="email" type="email" label="Email" check="email" :value="old('email')" :error="$errors->first('email')"
                          required autofocus autocomplete="username" />
            <button type="submit" class="btn btn-primary btn-block">Email password reset link</button>
        </form>

        <p class="auth-switch"><a class="auth-link" href="{{ route('login') }}">Back to log in</a></p>
    </x-gate-face>
@endsection
