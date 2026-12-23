<?php

namespace App\Http\Requests\App;

use Illuminate\Validation\Rule;
use Illuminate\Foundation\Http\FormRequest;

class ProfileRequest extends FormRequest
{
    public const CURRENCIES = ['USD', 'GBP', 'EUR', 'NGN', 'GHS', 'KES', 'ZAR', 'CAD', 'AUD', 'INR', 'AED'];

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $user = $this->user();
        $changingEmail = strtolower((string) $this->input('email')) !== $user->email;

        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:190', Rule::unique('users', 'email')->ignore($user)],
            'current_password' => $changingEmail && $user->password ? ['required', 'current_password:web'] : ['nullable'],
            'country' => ['nullable', Rule::in(array_keys(require resource_path('content/countries.php')))],
            'timezone' => ['required', Rule::in(\DateTimeZone::listIdentifiers())],
            'display_currency' => ['required', Rule::in(self::CURRENCIES)],
            'theme' => ['required', Rule::in(['light', 'dark', 'system'])],
        ];
    }

    public function messages(): array
    {
        return ['current_password.required' => 'Enter your password to change your email.'];
    }
}
