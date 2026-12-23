<?php

namespace App\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class AcceptInvitationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the single-use token in the address is checked by the controller
    }

    public function rules(): array
    {
        // Signed-in people only press Accept. New people also choose a name and password.
        return $this->user('web') ? [] : [
            'name' => ['required', 'string', 'max:120'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'terms' => ['accepted'],
        ];
    }
}
