{{--
    Sign up: the back of the ticket, in two short steps. While you type, the ticket fills itself in.
    Only the side the page opened on shows old input and errors.
--}}
@php
    $old = fn (string $key, ?string $default = null) => $active ? old($key, $default) : $default;
    $error = fn (string $key) => $active ? $errors->first($key) : null;
    $role = $old('role', 'gig_worker');
    $step = $active && $errors->hasAny(['email', 'phone_number', 'password']) && ! $errors->hasAny(['role', 'name', 'entity_type', 'organisation_name']) ? 2 : 1;
@endphp

<x-gate-face name="signup" title="Sign up" side="right" :path="route('register', absolute: false)" line="Create your account." :active="$active">
    <x-slot:print>
        <dl class="stub-print" aria-hidden="true">
            <div><dt>Name</dt><dd data-print="name"></dd></div>
            <div class="is-filled"><dt>Role</dt><dd data-print="role">{{ \App\Enums\UserRole::tryFrom($role)?->label() }}</dd></div>
            <div hidden><dt>For</dt><dd data-print="for"></dd></div>
            <div class="is-filled"><dt>Issued</dt><dd>{{ now()->format('j M Y') }}</dd></div>
        </dl>
    </x-slot:print>

    <h1 class="auth-title">Create your account</h1>
    <p class="auth-subtitle">Your role, name and email cannot be changed later.</p>

    <form method="POST" action="{{ route('register') }}" class="auth-form" data-gate-form data-busy-label="Creating your account…" data-step="{{ $step }}">
        @csrf
        <div class="alert alert-error" role="alert" data-gate-alert hidden></div>

        <div class="step-head" aria-live="polite"><span class="bar"></span><span class="bar"></span><b data-step-label>Step {{ $step }} of 2</b></div>

        <div class="step step-1" data-step-part="1">
            <fieldset class="role-picker">
                <legend class="form-label">I want to&hellip;</legend>
                @foreach ([['gig_worker', 'Find jobs', 'I am a Gig Worker looking for short-term jobs.', 'Gig Worker'], ['contract_entity', 'Post jobs', 'I am a Contract Entity who needs work done.', 'Contract Entity']] as [$value, $title, $text, $print])
                    <label class="role-option">
                        <input type="radio" name="role" value="{{ $value }}" class="role-radio" data-role="{{ $print }}" @checked($role === $value)>
                        <span class="role-option-title">{{ $title }}</span>
                        <span class="role-option-text">{{ $text }}</span>
                    </label>
                @endforeach
            </fieldset>

            {{-- Contract Entity only: unfolds when that role is chosen. --}}
            <div class="role-section" data-role-section @if ($role !== 'contract_entity') hidden @endif>
                <div class="form-group">
                    <span class="form-label">Registering as</span>
                    <div class="radio-row">
                        @foreach (\App\Enums\EntityType::cases() as $type)
                            <label class="form-check">
                                <input type="radio" name="entity_type" value="{{ $type->value }}" @checked($old('entity_type', 'individual') === $type->value)>
                                {{ $type->label() }}
                            </label>
                        @endforeach
                    </div>
                    <p class="form-hint">The account type cannot be changed later.</p>
                </div>
                {{-- Business only: unfolds when that type is chosen. --}}
                <div class="org-part" data-organisation @if ($old('entity_type') !== 'business') hidden @endif>
                    <x-gate-field id="organisation_name" name="organisation_name" label="Organisation name" check="organisation"
                                  hint="The organisation name cannot be changed later."
                                  :value="$old('organisation_name')" :error="$error('organisation_name')" maxlength="150" autocomplete="organization" />
                </div>
            </div>

            <x-gate-field id="name" name="name" label="Full name" check="name" group="is-wide" :value="$old('name')" :error="$error('name')"
                          required maxlength="255" autocomplete="name" />
        </div>

        <div class="step step-2" data-step-part="2">
            <x-gate-field id="new_email" name="email" type="email" label="Email" check="email" :value="$old('email')" :error="$error('email')"
                          required maxlength="255" autocomplete="username" />
            <x-gate-field id="phone_number" name="phone_number" type="tel" label="Phone number" check="phone" :value="$old('phone_number')" :error="$error('phone_number')"
                          hint="Never shown on listings. Shared only with the other party after a Gig Worker is accepted."
                          required maxlength="20" placeholder="012-3456789" autocomplete="tel" />
            <x-gate-field id="new_password" name="password" type="password" label="Password" check="new-password" :error="$error('password')"
                          required autocomplete="new-password" />
            <x-gate-field id="password_confirmation" name="password_confirmation" type="password" label="Confirm password" check="again"
                          required autocomplete="new-password" />
            @include('auth.partials.rules')
        </div>

        <div class="step-nav">
            <button type="button" class="btn btn-outline step-back" data-step-back>Back</button>
            <button type="button" class="btn btn-primary step-next" data-step-next>Next</button>
            <button type="submit" class="btn btn-primary">Create account</button>
        </div>
    </form>

    <p class="auth-switch">
        Already registered?
        <a class="auth-link" href="{{ route('login') }}" data-flip="login">Log in</a>
    </p>
</x-gate-face>
