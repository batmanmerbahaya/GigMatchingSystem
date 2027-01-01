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
                    <p class="panel-subtitle">Use a long, random password to keep your account secure.</p>
                </div>
            </div>
            <form method="POST" action="{{ route('password.update') }}" class="panel-body">
                @csrf
                @method('PUT')

                <div class="form-group">
                    <label for="current_password" class="form-label">Current password</label>
                    <input id="current_password" name="current_password" type="password"
                           class="form-input @error('current_password', 'updatePassword') is-invalid @enderror"
                           autocomplete="current-password">
                    @error('current_password', 'updatePassword')
                        <p class="form-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="form-group">
                    <label for="password" class="form-label">New password</label>
                    <input id="password" name="password" type="password"
                           class="form-input @error('password', 'updatePassword') is-invalid @enderror"
                           autocomplete="new-password">
                    @error('password', 'updatePassword')
                        <p class="form-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="form-group">
                    <label for="password_confirmation" class="form-label">Confirm password</label>
                    <input id="password_confirmation" name="password_confirmation" type="password"
                           class="form-input" autocomplete="new-password">
                    @error('password_confirmation', 'updatePassword')
                        <p class="form-error">{{ $message }}</p>
                    @enderror
                </div>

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
            <form method="POST" action="{{ route('profile.destroy') }}" class="panel-body"
                  data-confirm="Delete your account? You will not be able to log in again."
                  data-confirm-ok="Yes, delete account" data-confirm-tone="danger">
                @csrf
                @method('DELETE')

                @if ($hasUnfinishedWork)
                    <div class="alert alert-warning">
                        You have an accepted job that is not yet Completed. Your account can be deleted once the job is Completed.
                    </div>
                @endif

                <div class="form-group">
                    <label for="delete_password" class="form-label">Confirm with your password</label>
                    <input id="delete_password" name="password" type="password"
                           class="form-input @error('password', 'userDeletion') is-invalid @enderror"
                           autocomplete="current-password" required>
                    @error('password', 'userDeletion')
                        <p class="form-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-danger" @disabled($hasUnfinishedWork)>Delete account</button>
                </div>
            </form>
        </div>
        </div>
        </div>

    </div>
@endsection
