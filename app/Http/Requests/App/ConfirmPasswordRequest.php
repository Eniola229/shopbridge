<?php

namespace App\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;

class ConfirmPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        // Google-only accounts have no password to confirm.
        return $this->user()->password ? ['current_password' => ['required', 'current_password:web']] : [];
    }
}
