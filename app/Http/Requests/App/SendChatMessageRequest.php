<?php

namespace App\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;

class SendChatMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->businessRole() !== 'viewer';
    }

    public function rules(): array
    {
        return [
            'text' => ['nullable', 'string', 'max:10000'],
            'key' => ['nullable', 'string', 'max:255'],
            'token' => ['required', 'string', 'max:36', 'regex:/^[A-Za-z0-9-]+$/'],
        ];
    }
}
