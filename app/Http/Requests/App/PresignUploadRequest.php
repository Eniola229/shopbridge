<?php

namespace App\Http\Requests\App;

use Illuminate\Validation\Rule;
use Illuminate\Foundation\Http\FormRequest;

class PresignUploadRequest extends FormRequest
{
    public const CHAT_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'video/mp4', 'application/pdf'];

    public function authorize(): bool
    {
        if ($this->input('purpose') === 'chat') {
            return $this->user()->businessRole() !== 'viewer';
        }

        return $this->input('purpose') === 'avatar' || $this->user()->canManageProducts();
    }

    public function rules(): array
    {
        $max = config('shopbridge.uploads.max_mb') * 1048576;

        return [
            'type' => ['required', Rule::in($this->input('purpose') === 'chat' ? self::CHAT_TYPES : array_keys(config('shopbridge.uploads.types')))],
            'size' => ['required', 'integer', 'min:1', 'max:'.$max],
            'purpose' => ['required', Rule::in(['product', 'avatar', 'bookable', 'availability', 'chat'])],
        ];
    }

    public function messages(): array
    {
        return ['size.max' => 'That picture is too large.'];
    }
}
