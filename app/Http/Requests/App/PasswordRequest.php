<?php

namespace App\Http\Requests\App;

use Illuminate\Validation\Rules\Password;
use Illuminate\Foundation\Http\FormRequest;

class PasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $rules = ['password' => ['required', 'confirmed', Password::defaults()]];
        if ($this->user()->password) {
            $rules['current_password'] = ['required', 'current_password:web'];
        }

        return $rules;
    }
}
