{{-- Log in: the front of the ticket. Only the side the page opened on shows old input and errors. --}}
@php
    $old = fn (string $key) => $active ? old($key) : null;
    $error = fn (string $key) => $active ? $errors->first($key) : null;
@endphp

<x-gate-face name="login" title="Log in" :path="route('login', absolute: false)" line="Short-term jobs, all in one place." :active="$active">
    <h1 class="auth-title">Welcome back</h1>
    <p class="auth-subtitle">Log in to your account to continue.</p>

    @if ($active && session('status'))
        <div class="alert alert-success" role="status">{{ session('status') }}</div>
    @endif

    <form method="POST" action="{{ route('login') }}" class="auth-form" data-gate-form data-busy-label="Logging in…">
        @csrf
        <div class="alert alert-error" role="alert" data-gate-alert hidden></div>

        <x-gate-field id="email" name="email" type="email" label="Email" check="email" :value="$old('email')" :error="$error('email')"
                      required autocomplete="username" :autofocus="$active" />
        <x-gate-field id="password" name="password" type="password" label="Password" :error="$error('password')"
                      required autocomplete="current-password" />

        <div class="form-row-between">
            <label class="form-check">
                <input type="checkbox" name="remember" class="form-checkbox" @checked($old('remember'))>
                <span>Remember me</span>
            </label>
            <a class="auth-link" href="{{ route('password.request') }}">Forgot password?</a>
        </div>

        <button type="submit" class="btn btn-primary btn-block">Log in</button>
    </form>

    <p class="auth-switch">
        No account yet?
        <a class="auth-link" href="{{ route('register') }}" data-flip="signup">Sign up</a>
    </p>
</x-gate-face>
