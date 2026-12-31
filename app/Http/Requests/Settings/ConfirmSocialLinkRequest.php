<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

class ConfirmSocialLinkRequest extends FormRequest
{
    public function rules(): array
    {
        return ['current_password' => ['required', 'string', 'current_password'], 'confirm' => ['accepted']];
    }
}
