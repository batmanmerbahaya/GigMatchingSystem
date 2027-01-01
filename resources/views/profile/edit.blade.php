@extends('layouts.app')

@section('title', 'Profile')
@section('page-title', 'Profile')

@section('content')
    <div class="settings-stack">

        <div class="panel">
            <div class="panel-body profile-summary">
                <div>
                    <p class="party-role">{{ $user->role->label() }}</p>
                    <p class="party-name">{{ $user->displayName() }}</p>
                </div>
                <x-rating :user="$user" />
            </div>
        </div>

        <div class="settings-cols">
        <div>
        {{-- UC15 Manage Profile. The details from registration are fixed (PRO-05). --}}
        <div class="panel">
            <div class="panel-header">
                <div>
                    <h2 class="panel-title">Account details</h2>
                    <p class="panel-subtitle">These details were given at registration and cannot be changed.</p>
                </div>
            </div>
            <dl class="panel-body form-grid locked-details">
                <div>
                    <dt class="form-label">Full name</dt>
                    <dd>{{ $user->name }}</dd>
                </div>
                <div>
                    <dt class="form-label">Email</dt>
                    <dd>{{ $user->email }} <span class="form-hint">({{ $user->hasVerifiedEmail() ? 'verified' : 'not verified yet' }})</span></dd>
                </div>
                @if ($user->isContractEntity())
                    <div>
                        <dt class="form-label">Account type</dt>
                        <dd>{{ $user->contractEntity?->entity_type?->label() }}</dd>
                    </div>
                    @if (filled($user->contractEntity?->organisation_name))
                        <div>
                            <dt class="form-label">Organisation name</dt>
                            <dd>{{ $user->contractEntity->organisation_name }}</dd>
                        </div>
                    @endif
                @endif
            </dl>
        </div>

        {{-- Read only until Edit profile is clicked (PRO-07). --}}
        <div class="panel" id="profile-information">
            <div class="panel-header">
                <div>
                    <h2 class="panel-title">Profile information</h2>
                    <p class="panel-subtitle">Your phone number is only shown to the other party after a Gig Worker is accepted.</p>
                </div>
            </div>
            @if (! $editing)
            <div class="panel-body">
                <dl class="locked-details">
                    <div>
                        <dt class="form-label">Phone number</dt>
                        <dd>{{ $user->phone_number ?: 'Not given' }}</dd>
                    </div>
                    @if ($user->isGigWorker())
                        <div>
                            <dt class="form-label">Bio <span class="form-hint">(shown to Contract Entities when you apply)</span></dt>
                            <dd class="text-prewrap">{{ $user->gigWorker?->bio ?: 'Not written yet' }}</dd>
                        </div>
                    @endif
                </dl>
                <div class="form-actions">
                    <a href="{{ route('profile.edit', ['edit' => 1]) }}#profile-information" class="btn btn-primary">Edit profile</a>
                </div>
            </div>
            @else
            <form method="POST" action="{{ route('profile.update') }}" class="panel-body">
                @csrf
                @method('PATCH')

                <div class="form-group">
                    <label for="phone_number" class="form-label">Phone number</label>
                    <input id="phone_number" name="phone_number" type="tel" maxlength="20"
                           class="form-input @error('phone_number') is-invalid @enderror"
                           value="{{ old('phone_number', $user->phone_number) }}" required autocomplete="tel">
                    @error('phone_number')
                        <p class="form-error">{{ $message }}</p>
                    @enderror
                </div>

                @if ($user->isGigWorker())
                    <div class="form-group">
                        <label for="bio" class="form-label">Bio <span class="form-hint">(shown to Contract Entities when you apply)</span></label>
                        <textarea id="bio" name="bio" rows="4" maxlength="1000"
                                  class="form-textarea @error('bio') is-invalid @enderror">{{ old('bio', $user->gigWorker?->bio) }}</textarea>
                        @error('bio')
                            <p class="form-error">{{ $message }}</p>
                        @enderror
                    </div>
                @endif

                <div class="form-actions">
                    <a href="{{ route('profile.edit') }}" class="btn btn-outline">Cancel</a>
                    <button type="submit" class="btn btn-primary">Save profile</button>
                </div>
            </form>
            @endif
        </div>

        </div>

        <div>
        {{-- Update password --}}
        <div class="panel">
            <div class="panel-header">
                <div>
                    <h2 class="panel-title">Update password</h2>
                    <p class="panel-subtitle">Enter your current password, then choose a new one.</p>
                </div>
            </div>
            <form method="POST" action="{{ route('password.update') }}" class="panel-body" data-password-form>
                @csrf
                @method('PUT')

                <x-gate-field id="current_password" name="current_password" type="password" label="Current password"
                              :error="$errors->updatePassword->first('current_password')" required autocomplete="current-password" />
                <x-gate-field id="password" name="password" type="password" label="New password" check="new-password"
                              :error="$errors->updatePassword->first('password')" required autocomplete="new-password" />
                @include('auth.partials.rules')
                <x-gate-field id="password_confirmation" name="password_confirmation" type="password" label="Confirm new password" check="again"
                              :error="$errors->updatePassword->first('password_confirmation')" required autocomplete="new-password" />

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">Update password</button>
                </div>
            </form>
        </div>

        {{-- UC20 Delete Account --}}
        <div class="panel panel-danger">
            <div class="panel-header">
                <div>
                    <h2 class="panel-title">Delete account</h2>
                    <p class="panel-subtitle">
                        Your name, email, phone number and profile details are removed. Your open jobs are closed and
                        pending applications cancelled. Past jobs, submissions, notes and reviews are kept, under
                        the name "Deleted account", so the other party keeps their records.
                    </p>
                </div>
            </div>
            <form method="POST" action="{{ route('profile.destroy') }}" class="panel-body" data-password-form
                  data-confirm="Delete your account? You will not be able to log in again."
                  data-confirm-ok="Yes, delete account" data-confirm-tone="danger">
                @csrf
                @method('DELETE')

                @if ($hasUnfinishedWork)
                    <div class="alert alert-warning">
                        You have an accepted job that is not yet Completed. Your account can be deleted once the job is Completed.
                    </div>
                @endif

                <x-gate-field id="delete_password" name="password" type="password" label="Confirm with your password"
                              :error="$errors->userDeletion->first('password')" required autocomplete="current-password" />

                <div class="form-actions">
                    <button type="submit" class="btn btn-danger" @disabled($hasUnfinishedWork)>Delete account</button>
                </div>
            </form>
        </div>
        </div>
        </div>

    </div>
@endsection
