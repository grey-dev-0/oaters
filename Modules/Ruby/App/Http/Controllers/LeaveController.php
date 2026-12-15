<?php

namespace Modules\Ruby\App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use Modules\Common\App\Models\Contact;
use Modules\Ruby\App\Http\Requests\LeaveRecordRequest;
use Modules\Ruby\App\Http\Requests\LeaveRequest;
use Modules\Ruby\App\Models\Leave;
use Modules\Ruby\App\Support\ContactVisibility;

class LeaveController extends Controller
{
    public function getIndex()
    {
        $members = Contact::activeRecruit()->orderBy('name')->pluck('name', 'id');

        return view('ruby::leaves', compact('members'));
    }

    public function postIndex()
    {
        return \DataTables::of($this->leavesQuery())
            ->addColumn('actions', fn () => view('ruby::actions.leaves'))
            ->filter(function ($query) {
                $this->filterLeaves($query);
            })->rawColumns(['actions'])->make();
    }

    /**
     * Stores a self-service leave request: the member is the signed-in
     * member's profile - never a form input - and the request lands as
     * pending (FR-006).
     */
    public function postRequest(LeaveRequest $request)
    {
        $member = $request->user()->contact()->first();
        if ($member === null) {
            // Boundary defense: contactless accounts are structurally
            // prevented (FR-020), but legacy rows still get a clean refusal.
            throw ValidationException::withMessages(['contact_id' => trans('ruby::leaves.no_profile')]);
        }

        $data = $request->validated();
        $this->assertNoOverlap($member->id, $data, null);

        Leave::create($data + ['contact_id' => $member->id]);

        return response()->json(['success' => true, 'message' => trans('ruby::leaves.requested')]);
    }

    /**
     * Withdraws the viewer's own pending request with a single action - no
     * confirmation (FR-019). Decided or foreign records fail cleanly, and a
     * concurrent decision wins whichever action lands first.
     */
    public function postWithdraw(Request $request)
    {
        $member = $request->user()->contact()->first();

        $withdrawn = $member !== null && (bool) Leave::whereKey($request->input('id'))
            ->where('contact_id', $member->id)
            ->whereNull('status')
            ->delete();

        if (! $withdrawn) {
            throw ValidationException::withMessages(['id' => trans('ruby::leaves.withdraw_not_allowed')]);
        }

        return response()->json(['success' => true, 'message' => trans('ruby::leaves.withdrawn')]);
    }

    /**
     * Records a leave on behalf of a member (stored approved - HR is the
     * granting authority, FR-009) or edits one, preserving the record's
     * status and original creation date (FR-010).
     */
    public function postCreateOrUpdate(LeaveRecordRequest $request)
    {
        $data = $request->validated();
        $leave = $request->filled('id') ? Leave::findOrFail($request->input('id')) : null;

        // An unchanged (possibly deactivated) member stays valid on edit;
        // new selections require an active member (spec edge case).
        $unchangedMember = $leave !== null && (int) $leave->contact_id === (int) $data['contact_id'];
        if (! $unchangedMember && ! Contact::activeRecruit()->whereKey($data['contact_id'])->exists()) {
            throw ValidationException::withMessages(['contact_id' => trans('ruby::leaves.validation_contact_inactive')]);
        }

        $this->assertNoOverlap((int) $data['contact_id'], $data, $leave?->id);

        if ($leave !== null) {
            $leave->fill($data)->save();

            return response()->json(['success' => true, 'message' => trans('ruby::leaves.updated')]);
        }

        Leave::create($data + ['status' => true]);

        return response()->json(['success' => true, 'message' => trans('ruby::leaves.created')]);
    }

    /**
     * Approves a record with a single action, guarded so a record already in
     * the target status no-ops cleanly (FR-008) - decisions are revisable
     * both ways until the record is deleted.
     */
    public function postApprove(Request $request)
    {
        return $this->decide($request, true);
    }

    /**
     * Rejects a record with a single action (FR-008).
     */
    public function postReject(Request $request)
    {
        return $this->decide($request, false);
    }

    /**
     * Permanently removes a record after its explicit client-side
     * confirmation (FR-011) - the schema has no soft-delete column.
     */
    public function postDelete(Request $request)
    {
        Leave::whereKey($request->input('id'))->delete();

        return response()->json(['success' => true, 'message' => trans('ruby::leaves.deleted')]);
    }

    /**
     * The scoped leaves feed: member, type, status, start/end - newest start
     * first (the blade's default order). The member renders even when
     * deactivated (the F-101 notices pattern).
     */
    private function leavesQuery()
    {
        $query = Leave::with([
            'contact' => fn ($contact) => $contact->withTrashed(),
        ])->select('r_leaves.*');

        // FR-017: three-tier visibility - own records, managed departments'
        // members, or the whole organization for manage-leaves holders. An
        // empty id set is the lowest tier (nothing visible), not "no scope".
        if (($ids = ContactVisibility::ids(request()->user(), 'manage-leaves')) !== null) {
            $query->whereIn('r_leaves.contact_id', $ids);
        }

        return $query;
    }

    /**
     * Applies the feed's filters: member name (all members within the
     * viewer's scope, including deactivated ones), type, status and start
     * date range.
     */
    private function filterLeaves($query): void
    {
        \DataTablesHelper::filterByDate($query, ['r_leaves.starts_at'], false);
        $columns = \DataTablesHelper::getColumns();
        // Column keys are guarded: non-standard clients may omit some columns (F-104).
        // Empty search values arrive as null (ConvertEmptyStringsToNull).
        if (isset($columns['type']) && ! empty($type = request("columns.{$columns['type']}.search.value"))) {
            $query->whereIn('type', (array) $type);
        }
        if (isset($columns['status']) && ! empty($status = request("columns.{$columns['status']}.search.value"))) {
            // Pending is the absence of a decision (status null).
            match ($status) {
                'pending' => $query->whereNull('status'),
                'approved' => $query->where('status', 1),
                'rejected' => $query->where('status', 0),
                default => null,
            };
        }
        if (isset($columns['contact.name']) && ! empty($member = trim((string) request("columns.{$columns['contact.name']}.search.value")))) {
            $query->whereHas('contact', fn ($contact) => $contact->withTrashed()->where('name', 'like', "%{$member}%"));
        }
    }

    /**
     * Refuses a date range overlapping the member's pending or approved
     * leaves - rejected records never conflict (FR-007).
     */
    private function assertNoOverlap(int $contactId, array $data, ?int $ignoreId): void
    {
        $conflict = Leave::where('contact_id', $contactId)
            ->where(fn ($query) => $query->whereNull('status')->orWhere('status', 1))
            ->whereDate('starts_at', '<=', $data['ends_at'])
            ->whereDate('ends_at', '>=', $data['starts_at'])
            ->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->exists();

        if ($conflict) {
            throw ValidationException::withMessages(['starts_at' => trans('ruby::leaves.validation_overlap')]);
        }
    }

    /**
     * Flips a record's decision with a guarded update: records already in
     * the target status match nothing and fail cleanly (first action wins).
     */
    private function decide(Request $request, bool $status)
    {
        $decided = Leave::whereKey($request->input('id'))
            ->where(fn ($query) => $query->whereNull('status')->orWhere('status', $status ? 0 : 1))
            ->update(['status' => $status]);

        if (! $decided) {
            throw ValidationException::withMessages(['id' => trans('ruby::leaves.already_decided')]);
        }

        return response()->json(['success' => true, 'message' => trans('ruby::leaves.'.($status ? 'approved' : 'rejected'))]);
    }
}
