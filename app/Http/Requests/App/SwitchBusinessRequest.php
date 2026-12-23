<?php

namespace App\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;

class SwitchBusinessRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'business_id' => ['required', 'uuid'],
        ];
    }
}
