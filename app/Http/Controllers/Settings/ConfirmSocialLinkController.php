<?php

namespace App\Http\Controllers\Settings;

use App\Http\Requests\Settings\ConfirmSocialLinkRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ConfirmSocialLinkController
{
    public function __invoke(ConfirmSocialLinkRequest $request): RedirectResponse
    {
        $pending = $request->session()->pull('social_link');
        DB::transaction(function () use ($request, $pending): void {
            $user = User::lockForUpdate()->findOrFail($request->user()->id);
            if (! $pending || $pending['user'] !== $user->id || $pending['expires'] <= now()->timestamp
                || $pending['provider'] !== 'google' || $user->social_provider || ! $user->hasVerifiedEmail() || $user->is_system_user
                || $user->email !== $pending['email'] || $user->password !== $request->user()->password
                || User::where('social_provider', $pending['provider'])->where('social_provider_id', $pending['id'])->exists()) {
                throw ValidationException::withMessages(['confirm' => 'Koppeling verlopen of niet beschikbaar.']);
            }
            $user->update(['social_provider' => $pending['provider'], 'social_provider_id' => $pending['id']]);
        });
        $request->session()->regenerate();

        return to_route('edit-account');
    }
}
