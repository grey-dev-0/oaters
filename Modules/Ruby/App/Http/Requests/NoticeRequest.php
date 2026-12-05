<?php

namespace Modules\Ruby\App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class NoticeRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * The recipient's active-membership rule is enforced in the controller:
     * an unchanged (possibly deactivated) recipient stays valid on edit
     * (spec edge case), only new selections require an active member.
     */
    public function rules(): array
    {
        return [
            'contact_id' => ['required', 'integer', Rule::exists('lc_contacts', 'id')],
            'type' => ['required', 'in:notice,warning,termination'],
            'content' => ['required', 'string'],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function messages(): array
    {
        return [
            'contact_id.required' => trans('ruby::notices.validation_contact_required'),
            'contact_id.integer' => trans('ruby::notices.validation_contact_required'),
            'contact_id.exists' => trans('ruby::notices.validation_contact_required'),
            'type.in' => trans('ruby::notices.validation_type'),
            'content.required' => trans('ruby::notices.validation_content'),
            'content.string' => trans('ruby::notices.validation_content'),
        ];
    }

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true; // gated by the route's can:manage-notices middleware
    }
}
