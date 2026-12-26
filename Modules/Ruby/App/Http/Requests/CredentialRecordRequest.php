<?php

namespace Modules\Ruby\App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CredentialRecordRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * Record and edit share one class (the ContactRequest shape): the file
     * is a required upload on record and an optional replacement on edit;
     * the active-member rule runs in the controller, where the edited
     * record's unchanged member is known (FR-006/FR-011).
     */
    public function rules(): array
    {
        return [
            'id' => ['nullable', 'integer'],
            'contact_id' => ['required', 'integer'],
            'credential_type_id' => ['required', 'integer', 'exists:r_credential_types,id'],
            'title' => ['required', 'string', 'max:255'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'file' => [$this->filled('id') ? 'nullable' : 'required', 'file'],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function messages(): array
    {
        return [
            'contact_id.required' => trans('ruby::credentials.validation_contact_required'),
            'contact_id.integer' => trans('ruby::credentials.validation_contact_required'),
            'credential_type_id.required' => trans('ruby::credentials.validation_type'),
            'credential_type_id.exists' => trans('ruby::credentials.validation_type'),
            'title.required' => trans('ruby::credentials.validation_title'),
            'title.string' => trans('ruby::credentials.validation_title'),
            'file.required' => trans('ruby::credentials.validation_file'),
            'starts_at.required' => trans('ruby::credentials.validation_starts_at'),
            'starts_at.date' => trans('ruby::credentials.validation_starts_at'),
            'ends_at.date' => trans('ruby::credentials.validation_ends_after'),
            'ends_at.after_or_equal' => trans('ruby::credentials.validation_ends_after'),
        ];
    }

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true; // the route's can:manage-credentials middleware gates writes
    }
}
