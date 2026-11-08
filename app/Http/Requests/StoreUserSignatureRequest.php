<?php

namespace App\Http\Requests;

use App\Models\UserSignature;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreUserSignatureRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('create', UserSignature::class);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'signature' => ['required', 'file', 'image', 'mimetypes:image/png,image/jpeg', 'max:512', 'dimensions:min_width=20,min_height=10,max_width=2000,max_height=2000'],
            'expected_signature' => ['present', 'nullable', 'uuid'],
        ];
    }
}
