<?php

namespace App\Http\Requests;

use App\Models\CompanyDocument;
use App\Services\CompanyDocumentContentService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

class StoreCompanyDocumentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('create', CompanyDocument::class);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'category' => ['required', 'string', 'max:100'],
            'header' => ['nullable', 'string', 'max:200'],
            'content' => ['required', 'array'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if (! $validator->errors()->has('content')) {
                try {
                    app(CompanyDocumentContentService::class)->validate($this->input('content'));
                } catch (ValidationException $exception) {
                    $validator->errors()->add('content', $exception->errors()['content'][0]);
                }
            }
        }];
    }
}
