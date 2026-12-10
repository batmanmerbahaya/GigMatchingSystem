@extends('layouts.guest')

@section('title', 'Reset password')

@section('content')
    <x-gate-face name="reset" title="Reset password" line="Choose a new password for your account.">
        <h1 class="auth-title">Reset your password</h1>
        <p class="auth-subtitle">Choose a new password for your account.</p>

        <form method="POST" action="{{ route('password.store') }}" class="auth-form">
            @csrf
            <input type="hidden" name="token" value="{{ $request->route('token') }}">

            <x-gate-field id="email" name="email" type="email" label="Email" check="email" :value="old('email', $request->email)" :error="$errors->first('email')"
                          required autocomplete="username" />
            <x-gate-field id="password" name="password" type="password" label="New password" check="new-password" :error="$errors->first('password')"
                          required autofocus autocomplete="new-password" />
            @include('auth.partials.rules')
            <x-gate-field id="password_confirmation" name="password_confirmation" type="password" label="Confirm new password" check="again"
                          :error="$errors->first('password_confirmation')" required autocomplete="new-password" />
            <button type="submit" class="btn btn-primary btn-block">Reset password</button>
        </form>
    </x-gate-face>
@endsection
