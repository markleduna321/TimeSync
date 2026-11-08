<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class SignCompanyDocumentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('sign', $this->route('companyDocumentRelease'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'consent' => ['required', 'accepted'],
            'password' => ['required', 'string', 'current_password:web'],
            'signature_uuid' => ['required', 'uuid'],
            'content_hash' => ['required', 'string', 'size:64'],
        ];
    }
}
