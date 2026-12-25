<?php

namespace App\Http\Requests\App;

use Illuminate\Validation\Rule;
use Illuminate\Foundation\Http\FormRequest;

class PresignUploadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->input('purpose') === 'avatar' || $this->user()->canManageProducts();
    }

    public function rules(): array
    {
        $max = config('shopbridge.uploads.max_mb') * 1048576;

        return [
            'type' => ['required', Rule::in(array_keys(config('shopbridge.uploads.types')))],
            'size' => ['required', 'integer', 'min:1', 'max:'.$max],
            'purpose' => ['required', Rule::in(['product', 'avatar', 'bookable', 'availability'])],
        ];
    }

    public function messages(): array
    {
        return ['size.max' => 'That picture is too large.'];
    }
}
