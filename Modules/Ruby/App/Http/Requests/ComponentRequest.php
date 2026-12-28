<?php

namespace Modules\Ruby\App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;
use Modules\Ruby\App\Models\PayrollComponent;

class ComponentRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * Record and edit share one class (the DepartmentRequest shape): the
     * duplicate rule runs in handle(), where the edited record's own id is
     * known (FR-008).
     */
    public function rules(): array
    {
        $rules = [
            'type' => ['required', 'in:basic,allowance,incentive'],
            'en.title' => ['required', 'string', 'min:3', 'max:255'],
            'ar.title' => ['required', 'string', 'min:3', 'max:255'],
        ];
        if ($this->route()->getName() == 'ruby::components.update') {
            $rules += ['id' => ['required', 'integer', 'exists:r_payroll_components,id']];
        }

        return $rules;
    }

    /**
     * {@inheritdoc}
     */
    public function messages(): array
    {
        return [
            'type.required' => trans('ruby::components.validation_type'),
            'type.in' => trans('ruby::components.validation_type'),
            'en.title.required' => trans('ruby::components.validation_title_en'),
            'en.title.string' => trans('ruby::components.validation_title_en'),
            'en.title.min' => trans('ruby::components.validation_title_en'),
            'en.title.max' => trans('ruby::components.validation_title_en'),
            'ar.title.required' => trans('ruby::components.validation_title_ar'),
            'ar.title.string' => trans('ruby::components.validation_title_ar'),
            'ar.title.min' => trans('ruby::components.validation_title_ar'),
            'ar.title.max' => trans('ruby::components.validation_title_ar'),
        ];
    }

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true; // the route's can:manage-payroll-components middleware gates writes
    }

    /**
     * Handles component create / update requests through the Translatable
     * nested locale arrays (the degrees write shape) - FR-005/FR-006.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function handle()
    {
        $data = $this->only(['type', 'en', 'ar']);
        $component = $this->filled('id') ? PayrollComponent::findOrFail($this->input('id')) : null;

        $this->assertNoDuplicate($data, $component?->id);

        if ($component !== null) {
            $component->update($data);

            return response()->json(['success' => true, 'message' => trans('ruby::components.updated')]);
        }

        PayrollComponent::create($data);

        return response()->json(['success' => true, 'message' => trans('ruby::components.created')]);
    }

    /**
     * Refuses an exact duplicate (FR-008): another definition of the same
     * type holding the same title in the same language - excluding the
     * edited record itself. The key is type + language + title, so the
     * same title under a different type is accepted (spec edge case).
     */
    private function assertNoDuplicate(array $data, ?int $ignoreId): void
    {
        $duplicate = PayrollComponent::where('type', $data['type'])
            ->where(fn ($query) => $query
                ->whereHas('translations', fn ($translations) => $translations->where('locale', 'en')->where('title', $data['en']['title']))
                ->orWhereHas('translations', fn ($translations) => $translations->where('locale', 'ar')->where('title', $data['ar']['title'])))
            ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages(['type' => trans('ruby::components.duplicate')]);
        }
    }
}
