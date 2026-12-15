<?php

namespace Modules\Ruby\App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LeaveRecordRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * The member's active-membership rule is enforced in the controller:
     * an unchanged (possibly deactivated) member stays valid on edit
     * (spec edge case), only new selections require an active member. The
     * overlap rule also runs there - it needs the target member.
     */
    public function rules(): array
    {
        return [
            'contact_id' => ['required', 'integer', Rule::exists('lc_contacts', 'id')],
            'type' => ['required', 'in:sick,casual,annual'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after_or_equal:starts_at'],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function messages(): array
    {
        return [
            'contact_id.required' => trans('ruby::leaves.validation_contact_required'),
            'contact_id.integer' => trans('ruby::leaves.validation_contact_required'),
            'contact_id.exists' => trans('ruby::leaves.validation_contact_required'),
            'type.required' => trans('ruby::leaves.validation_type'),
            'type.in' => trans('ruby::leaves.validation_type'),
            'starts_at.required' => trans('ruby::leaves.validation_starts_at'),
            'starts_at.date' => trans('ruby::leaves.validation_starts_at'),
            'ends_at.required' => trans('ruby::leaves.validation_ends_at'),
            'ends_at.date' => trans('ruby::leaves.validation_ends_at'),
            'ends_at.after_or_equal' => trans('ruby::leaves.validation_ends_after'),
        ];
    }

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true; // gated by the route's can:manage-leaves middleware
    }
}
