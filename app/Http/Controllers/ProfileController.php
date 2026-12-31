<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Models\User;
use App\Notifications\EmailChanged;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $oldEmail = $request->user()->email;
        $request->user()->fill($request->safe()->except('current_password'));
        $emailChanged = $request->user()->isDirty('email');

        if ($emailChanged) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        if ($emailChanged) {
            // A mail fault must not undo the change. The log keeps the fault.
            rescue(fn () => Notification::route('mail', $oldEmail)->notify(new EmailChanged));
        }

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        if ($this->isOnlyOwnerOfOthers($user)) {
            throw ValidationException::withMessages([
                'password' => 'You are the only owner of this instance, and other users exist. The instance must keep an owner, so you cannot delete this account.',
            ])->errorBag('userDeletion');
        }

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }

    /**
     * Without an owner, nobody can open the admin area, and the setup page
     * stays closed because users exist.
     */
    private function isOnlyOwnerOfOthers(User $user): bool
    {
        $others = User::query()->whereKeyNot($user->id);

        return $user->isOwner()
            && $others->clone()->exists()
            && ! $others->clone()->where('is_owner', true)->whereNull('deactivated_at')->exists();
    }
}
