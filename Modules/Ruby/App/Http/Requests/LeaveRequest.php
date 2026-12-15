<?php

namespace Modules\Ruby\App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LeaveRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * Self-service request rules (FR-006/FR-007): the member is resolved
     * from the signed-in profile in the controller, never an input. The
     * overlap rule also runs there - it needs the resolved member.
     */
    public function rules(): array
    {
        return [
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
        return true; // self-service: open to every module user (the route's can:ruby group)
    }
}
