<?php

namespace App\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;

class DisableTwoFactorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return $this->user()->password
            ? ['current_password' => ['required', 'current_password:web']]
            : ['code' => ['required', 'string', 'max:20']];
    }
}
