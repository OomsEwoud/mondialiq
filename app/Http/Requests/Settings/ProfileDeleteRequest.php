<?php

namespace App\Http\Requests\Settings;

use App\Concerns\PasswordValidationRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;

class ProfileDeleteRequest extends FormRequest
{
    use PasswordValidationRules;

    public function rules(): array
    {
        if (! $this->requiresPasswordConfirmation()) {
            return ['confirmation' => ['required', 'in:DELETE'], 'deletion_code' => ['bail', 'required', 'digits:8', function ($attribute, $value, $fail): void {
                $challenge = $this->session()->pull('deletion_challenge');
                if (! $challenge || $challenge['user'] !== $this->user()->id || $challenge['email'] !== $this->user()->email
                    || $challenge['expires'] <= now()->timestamp || ! Hash::check((string) $value, $challenge['hash'])) {
                    $fail('Code ongeldig of verlopen. Vraag een nieuwe code aan.');
                }
            }]];
        }

        return [
            'confirmation' => ['required', 'in:DELETE'], 'password' => $this->currentPasswordRules(),
        ];
    }

    private function requiresPasswordConfirmation(): bool
    {
        return filled($this->user()->getAttribute('password'));
    }
}
