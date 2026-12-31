<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeleteAccountController extends Controller
{
    public function __invoke(ProfileDeleteRequest $request): RedirectResponse
    {
        $user = $request->user();

        DB::transaction(function () use ($user): void {
            $locked = User::lockForUpdate()->findOrFail($user->id);
            abort_if($locked->is_system_user || ! $locked->hasVerifiedEmail()
                || $locked->only(['email', 'password', 'social_provider', 'social_provider_id']) !== $user->only(['email', 'password', 'social_provider', 'social_provider_id']), 403);
            if ($locked->ownedPredictionGroups()->lockForUpdate()->first()) {
                throw ValidationException::withMessages(['confirmation' => 'Draag eerst je groepen over via de ledenpagina of sluit ze zelf af.']);
            }
            $locked->delete();
            DB::afterCommit(fn () => $locked->removeUploadedAvatar());
        });
        Auth::guard()->logoutCurrentDevice();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
