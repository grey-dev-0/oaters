<?php

namespace Modules\Ruby\App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use Modules\Common\App\Models\Contact;
use Modules\Ruby\App\Http\Requests\NoticeRequest;
use Modules\Ruby\App\Models\Notice;
use Modules\Ruby\App\Support\ContactVisibility;

class NoticeController extends Controller
{
    public function getIndex()
    {
        $members = Contact::activeRecruit()->orderBy('name')->pluck('name', 'id');

        return view('ruby::notices', compact('members'));
    }

    public function postIndex()
    {
        $dataTable = tap(\DataTables::of($this->noticesQuery()), fn ($dataTable) => \DataTablesHelper::formatTimestampColumns($dataTable, ['created_at']));

        return $dataTable->addColumn('actions', fn () => view('ruby::actions.notices'))
            ->filter(function ($query) {
                $this->filterNotices($query);
            })->rawColumns(['actions'])->make();
    }

    /**
     * Creates a notice or updates an existing one. The author is the signed-in
     * member's profile - never a form input - and stays untouched on edit,
     * together with the original issue date (FR-005, FR-006).
     */
    public function postCreateOrUpdate(NoticeRequest $request)
    {
        $author = $request->user()->contact()->first();
        if ($author === null) {
            throw ValidationException::withMessages(['contact_id' => trans('ruby::notices.no_author')]);
        }

        $data = $request->validated();
        $notice = $request->filled('id') ? Notice::findOrFail($request->input('id')) : null;

        // An unchanged (possibly deactivated) recipient stays valid on edit;
        // new selections require an active member (spec edge case).
        $unchangedRecipient = $notice !== null && (int) $notice->contact_id === (int) $data['contact_id'];
        if (! $unchangedRecipient && ! Contact::activeRecruit()->whereKey($data['contact_id'])->exists()) {
            throw ValidationException::withMessages(['contact_id' => trans('ruby::notices.validation_contact_inactive')]);
        }

        if ($notice !== null) {
            $notice->fill($data)->save();

            return response()->json(['success' => true, 'message' => trans('ruby::notices.updated')]);
        }

        Notice::create($data + ['author_id' => $author->id]);

        return response()->json(['success' => true, 'message' => trans('ruby::notices.created')]);
    }

    /**
     * Permanently removes a record after its explicit client-side confirmation
     * (FR-007) - the schema has no soft-delete column.
     */
    public function postDelete(Request $request)
    {
        Notice::whereKey($request->input('id'))->delete();

        return response()->json(['success' => true, 'message' => trans('ruby::notices.deleted')]);
    }

    /**
     * The notices record trail: recipient, author, type, content, optional
     * payroll payment anchor - newest first (the blade's default order).
     * Recipient and author render even when the member is deactivated (F-101).
     * Scoped to the viewer's tier (FR-018): own records (issued or
     * concerning), managed departments' members, or the whole organization
     * for manage-notices holders.
     */
    private function noticesQuery()
    {
        $query = Notice::with([
            'author' => fn ($author) => $author->withTrashed(),
            'recipient' => fn ($recipient) => $recipient->withTrashed(),
            'payrollPayment',
        ])->select('r_notices.*');

        if (($ids = ContactVisibility::ids(request()->user(), 'manage-notices')) !== null) {
            $query->where(fn ($query) => $query->whereIn('author_id', $ids)->orWhereIn('contact_id', $ids));
        }

        return $query;
    }

    /**
     * Applies the trail's filters: type, recipient name, author name (all
     * members, including deactivated ones) and issue date range.
     */
    private function filterNotices($query): void
    {
        \DataTablesHelper::filterByDate($query, ['r_notices.created_at'], false);
        $columns = \DataTablesHelper::getColumns();
        // Column keys are guarded: non-standard clients may omit some columns (F-104).
        // Empty search values arrive as null (ConvertEmptyStringsToNull).
        if (isset($columns['type']) && ! empty($type = request("columns.{$columns['type']}.search.value"))) {
            $query->whereIn('type', (array) $type);
        }
        if (isset($columns['recipient.name']) && ! empty($recipient = trim((string) request("columns.{$columns['recipient.name']}.search.value")))) {
            $query->whereHas('recipient', fn ($contact) => $contact->withTrashed()->where('name', 'like', "%{$recipient}%"));
        }
        if (isset($columns['author.name']) && ! empty($author = trim((string) request("columns.{$columns['author.name']}.search.value")))) {
            $query->whereHas('author', fn ($contact) => $contact->withTrashed()->where('name', 'like', "%{$author}%"));
        }
    }
}
