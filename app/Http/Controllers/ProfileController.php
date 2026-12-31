<?php

namespace App\Http\Controllers;

use App\Exceptions\MoveNotPossible;
use App\Http\Requests\ProfileUpdateRequest;
use App\Support\JobTracker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * UC15 Manage Profile. The page is for viewing until Edit profile is
     * clicked. A refused save opens the form again with its errors.
     */
    public function edit(Request $request): View
    {
        $user = $request->user()->load('gigWorker', 'contractEntity');

        return view('profile.edit', [
            'user' => $user,
            'editing' => $request->boolean('edit')
                || $request->session()->get('errors')?->hasAny(['phone_number', 'bio']),
            'hasUnfinishedWork' => $user->hasUnfinishedWork(),
        ]);
    }

    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validated();

        DB::transaction(function () use ($user, $data) {
            $user->update(['phone_number' => $data['phone_number']]);

            if ($user->isGigWorker()) {
                $user->gigWorker()->updateOrCreate([], ['bio' => $data['bio'] ?? null]);
            }
        });

        return redirect()->route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * UC20 Delete Account: anonymise and keep (spec section 10).
     *
     * Blocked while the user has an accepted job that is not yet Completed.
     * Open jobs are closed and pending applications cancelled. Jobs,
     * applications, submissions, notes and reviews are kept so the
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
