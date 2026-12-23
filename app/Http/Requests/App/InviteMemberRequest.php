<?php

namespace App\Http\Requests\App;

use App\Models\BusinessMember;
use Illuminate\Validation\Rule;
use Illuminate\Foundation\Http\FormRequest;

class InviteMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manageTeam', $this->user()->business());
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'email:rfc', 'max:190'],
            'role' => ['required', Rule::in(BusinessMember::ASSIGNABLE)],
        ];
    }
}
