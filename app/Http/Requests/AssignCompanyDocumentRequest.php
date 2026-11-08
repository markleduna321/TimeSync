<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AssignCompanyDocumentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('assign', $this->route('companyDocument'));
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
            'reviewer_id' => ['required', 'integer', 'exists:users,id'],
            'approver_id' => [
                'required', 'integer',
                Rule::exists('users', 'id')->where(fn ($query) => $query->whereIn(
                    'id',
                    DB::table('role_user')
                        ->join('roles', 'roles.id', '=', 'role_user.role_id')
                        ->whereIn('roles.slug', ['manager', 'admin', 'super_admin'])
                        ->select('role_user.user_id')
                )),
            ],
        ];
    }
}
