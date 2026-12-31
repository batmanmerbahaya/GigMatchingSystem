<?php

namespace App\Http\Controllers;

use App\Enums\EntityType;
use App\Exceptions\MoveNotPossible;
use App\Http\Requests\ProfileUpdateRequest;
use App\Support\JobTracker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Throwable;

class ProfileController extends Controller
{
    /**
     * UC15 Manage Profile.
     */
    public function edit(Request $request): View
    {
        $user = $request->user()->load('gigWorker', 'contractEntity');

        return view('profile.edit', [
            'user' => $user,
            'entityTypes' => EntityType::cases(),
            'averageRating' => $user->averageRating(),
            'completedJobs' => $user->completedJobCount(),
            'hasUnfinishedWork' => $user->hasUnfinishedWork(),
        ]);
    }

    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validated();

        $user->fill([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone_number' => $data['phone_number'],
        ]);

        $emailChanged = $user->isDirty('email');

        if ($emailChanged) {
            $user->email_verified_at = null;
        }

        DB::transaction(function () use ($user, $data) {
            $user->save();

            if ($user->isGigWorker()) {
                $user->gigWorker()->updateOrCreate([], ['bio' => $data['bio'] ?? null]);
            } else {
                $isBusiness = $data['entity_type'] === EntityType::Business->value;

                $user->contractEntity()->updateOrCreate([], [
                    'entity_type' => $data['entity_type'],
                    'organisation_name' => $isBusiness ? $data['organisation_name'] : null,
                ]);
            }
        });

        if ($emailChanged) {
            try {
                $user->sendEmailVerificationNotification();
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return redirect()->route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * UC20 Delete Account: anonymise and keep (spec section 10).
     *
     * Blocked while the user has an accepted job that is not yet Completed.
     * Open jobs are closed and pending applications cancelled. Jobs,
     * applications, submissions, comments and reviews are kept so the
     * other party keeps their records.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        try {
            JobTracker::deleteAccount($request->user());
        } catch (MoveNotPossible $refused) {
            return back()->withErrors(['password' => $refused->getMessage()], 'userDeletion');
        }

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('status', 'Your account has been deleted.');
    }
}
