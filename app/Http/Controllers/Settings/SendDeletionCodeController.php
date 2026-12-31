<?php

namespace App\Http\Controllers\Settings;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class SendDeletionCodeController
{
    public function __invoke(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_if($user->password || ! $user->social_provider || ! $user->social_provider_id, 403);
        if (config('mail.mailers.'.config('mail.default').'.transport') === 'log') {
            throw ValidationException::withMessages(['deletion_code' => 'E-mailverzending is niet beschikbaar.']);
        }
        $code = (string) random_int(10000000, 99999999);
        Mail::raw("Code voor verwijdering van je MondialIQ-account: {$code}. Vijf minuten geldig. Deel deze code nooit.",
            fn ($mail) => $mail->to($user->email)->subject('Bevestig accountverwijdering'));
        $request->session()->put('deletion_challenge', ['user' => $user->id, 'email' => $user->email,
            'hash' => Hash::make($code), 'expires' => now()->addMinutes(5)->timestamp]);

        return back()->with('status', 'deletion-code-sent');
    }
}
