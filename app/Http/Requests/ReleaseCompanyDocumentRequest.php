<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ReleaseCompanyDocumentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('release', $this->route('companyDocument'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'lock_version' => ['required', 'integer', 'min:1'],
            'confirm_release' => ['required', 'accepted'],
            'audience' => ['sometimes', 'required', 'in:all,selected'],
            'recipient_ids' => ['required_if:audience,selected', 'prohibited_unless:audience,selected', 'array', 'min:1'],
            'recipient_ids.*' => ['required', 'integer', 'distinct', 'exists:users,id'],
        ];
    }
}
