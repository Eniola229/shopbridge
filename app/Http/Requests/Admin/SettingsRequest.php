<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class SettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user('admin')?->can('settings.edit');
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:60'],
            'support_email' => ['required', 'email'],
            'footer_text' => ['nullable', 'string', 'max:300'],
            'socials' => ['array'],
            'socials.*' => ['nullable', 'url:https', 'max:200'],
        ];
    }
}
