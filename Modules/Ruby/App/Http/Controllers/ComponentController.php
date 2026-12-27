<?php

namespace Modules\Ruby\App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use Modules\Ruby\App\Http\Requests\ComponentRequest;
use Modules\Ruby\App\Models\PayrollComponent;

class ComponentController extends Controller
{
    public function getIndex()
    {
        return view('ruby::components');
    }

    public function postIndex()
    {
        return \DataTables::of($this->componentsQuery())
            ->addColumn('actions', fn () => view('ruby::actions.components'))
            ->filter(function ($query) {
                $this->filterComponents($query);
            })->rawColumns(['actions'])->make();
    }

    /**
     * Fetches one definition for the edit prefill - both language titles
     * set explicitly, never guessed from the session locale (FR-006,
     * research.md).
     */
    public function getComponent(PayrollComponent $component)
    {
        return response()->json([
            'id' => $component->id,
            'type' => $component->type,
            'title_en' => $component->translate('en')?->title,
            'title_ar' => $component->translate('ar')?->title,
        ]);
    }

    public function postCreateOrUpdate(ComponentRequest $request)
    {
        return $request->handle();
    }

    /**
     * Permanently removes a definition after its explicit client-side
     * confirmation (FR-007) - refused while any salary composition or
     * payment still references it, because the schema's cascading keys
     * would otherwise strip the definition from every composing salary
     * silently (SC-003). The guard is live: a definition whose last
     * reference disappears becomes deletable.
     */
    public function postDelete(Request $request)
    {
        $component = PayrollComponent::find($request->input('id'));
        if ($component === null) {
            throw ValidationException::withMessages(['id' => trans('ruby::components.not_found')]);
        }

        if ($component->salaryComponents()->exists() || $component->paymentComponents()->exists()) {
            throw ValidationException::withMessages(['id' => trans('ruby::components.in_use')]);
        }

        $component->delete();

        return response()->json(['success' => true, 'message' => trans('ruby::components.deleted')]);
    }

    /**
     * The components feed: the localized title (the departments
     * translations shape), the colored type label input and the usage
     * count - ordered by type, then the active-locale title (FR-002).
     */
    private function componentsQuery()
    {
        $locale = app()->getLocale();

        // The select comes first: withCount appends its aggregate to the
        // column list, so a later select() would drop it (the usage count).
        return PayrollComponent::with([
            'translations' => fn ($translations) => $translations->select('payroll_component_id', 'title', 'locale')->whereLocale($locale),
        ])
            ->select('r_payroll_components.*')
            ->withCount('salaryComponents')
            // A locale-scoped left join used for ordering only (the title
            // column orders and searches through it) - deterministic
            // type-then-title ordering without yajra's relation-join
            // duplication, so no groupBy is needed (research.md).
            ->leftJoin('r_payroll_component_locales as ordered_locale', fn ($join) => $join
                ->on('ordered_locale.payroll_component_id', '=', 'r_payroll_components.id')
                ->where('ordered_locale.locale', $locale));
    }

    /**
     * Applies the feed's filter: the component type (FR-003).
     */
    private function filterComponents($query): void
    {
        $columns = \DataTablesHelper::getColumns();
        // Column keys are guarded: non-standard clients may omit some columns (F-104).
        // Empty search values arrive as null (ConvertEmptyStringsToNull).
        if (isset($columns['type']) && ! empty($type = request("columns.{$columns['type']}.search.value"))) {
            $query->whereIn('r_payroll_components.type', (array) $type);
        }
    }
}
