<?php

namespace App\Http\Controllers\Socialite;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Socialite\Concerns\HandlesSocialiteProviders;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Fortify\Events\TwoFactorAuthenticationChallenged;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;

class CallbackController extends Controller
{
    use HandlesSocialiteProviders;

    public function __invoke(Request $request, string $provider): RedirectResponse
    {
        $this->ensureSupportedProvider($provider);
        $request->session()->forget(['social_link', 'login.id', 'login.remember']);

        if ($redirect = $this->failedCallbackRedirect($request, $provider)) {
            return $redirect;
        }

        try {
            $identity = Socialite::driver($provider)->user();
        } catch (InvalidStateException) {
            return to_route('login')->withErrors(['socialite' => 'De aanmelding is verlopen. Probeer opnieuw.']);
        }
        $id = trim((string) $identity->getId());
        $email = trim((string) $identity->getEmail());
        if ($id === '' || strlen($id) > 255 || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return to_route('login')->withErrors(['socialite' => 'De aanbieder gaf geen geldige identiteit terug.']);
        }

        $user = User::where('social_provider', $provider)->where('social_provider_id', $id)->first();
        if ($user && ($user->is_system_user || ! hash_equals((string) $user->social_provider_id, $id))) {
            return to_route('login')->withErrors(['socialite' => 'Deze identiteit is niet beschikbaar.']);
        }
        if (! $user) {
            $verified = $provider === 'google' && ($identity->getRaw()['email_verified'] ?? false) === true;
            $existing = User::where('email', $email)->first();
            if ($existing) {
                if ($verified && ! $existing->is_system_user && ! $existing->social_provider && $existing->password) {
                    $request->session()->put('social_link', ['provider' => $provider, 'id' => $id, 'email' => $email, 'user' => $existing->id, 'expires' => now()->addMinutes(10)->timestamp]);

                    return to_route('login')->withErrors(['socialite' => 'Log in met je wachtwoord en bevestig de koppeling binnen tien minuten in je profiel.']);
                }

                return to_route('login')->withErrors(['socialite' => 'Gebruik je oorspronkelijke aanmeldmethode of herstel je wachtwoord.']);
            }
            if ($provider === 'google' && ! $verified) {
                return to_route('login')->withErrors(['socialite' => 'Bevestig eerst je e-mailadres bij Google.']);
            }
            $user = new User(['name' => $identity->getName() ?: $identity->getNickname() ?: $email,
                'email' => $email, 'password' => null, 'social_provider' => $provider, 'social_provider_id' => $id,
                'avatar' => $identity->getAvatar(), 'avatar_type' => $provider]);
            if ($verified) {
                $user->email_verified_at = now();
            }
            try {
                $user->save();
            } catch (UniqueConstraintViolationException) {
                return to_route('login')->withErrors(['socialite' => 'Deze identiteit is niet beschikbaar.']);
            }
            if (! $verified) {
                $user->sendEmailVerificationNotification();
            }
        }

        if ($user->hasEnabledTwoFactorAuthentication()) {
            $request->session()->put([
                'login.id' => $user->getKey(),
                'login.remember' => false,
            ]);

            TwoFactorAuthenticationChallenged::dispatch($user);

            return to_route('two-factor.login');
        }

        Auth::login($user);

        $request->session()->forget('url.intended');

        return to_route('dashboard');
    }

    private function failedCallbackRedirect(Request $request, string $provider): ?RedirectResponse
    {
        if ($request->has('error')) {
            return to_route('login')->withErrors([
                'socialite' => ucfirst($provider).' login was cancelled.',
            ]);
        }

        if (! $request->filled('code')) {
            return to_route('login')->withErrors([
                'socialite' => 'Social login could not be completed. Please try again.',
            ]);
        }

        return null;
    }
}
