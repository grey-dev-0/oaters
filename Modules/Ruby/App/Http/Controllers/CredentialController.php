<?php

namespace Modules\Ruby\App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\Common\App\Models\Contact;
use Modules\Ruby\App\Http\Requests\CredentialRecordRequest;
use Modules\Ruby\App\Models\Credential;
use Modules\Ruby\App\Models\CredentialType;
use Modules\Ruby\App\Models\Document;

class CredentialController extends Controller
{
    public function getIndex()
    {
        $members = Contact::activeRecruit()->orderBy('name')->pluck('name', 'id');
        $types = CredentialType::with('translations')->orderBy('id')->get();

        return view('ruby::credentials', compact('members', 'types'));
    }

    public function postIndex()
    {
        return \DataTables::of($this->credentialsQuery())
            ->addColumn('actions', fn () => view('ruby::actions.credentials'))
            // The document serializes with its download URL only for this
            // scoped feed (the profile setAppends pattern) - never a global
            // Document::$appends, which would change every serialization.
            // toArray(): an object return would be stringified by the
            // processor's row transform.
            ->editColumn('document', fn (Credential $credential) => $credential->document->setAppends(['download_url'])->toArray())
            ->filter(function ($query) {
                $this->filterCredentials($query);
            })->rawColumns(['actions'])->make();
    }

    /**
     * Records a credential on behalf of a member (FR-006) or edits one
     * (FR-008). The uploaded file lands on disk first, then the document and
     * its credential extension are written as one unit inside a transaction -
     * a failure can only orphan a harmless file, never a row pointing at
     * nothing (research.md write flows).
     */
    public function postCreateOrUpdate(CredentialRecordRequest $request)
    {
        $data = $request->validated();
        $credential = $request->filled('id') ? Credential::with('document')->find($request->input('id')) : null;
        if ($credential === null && $request->filled('id')) {
            throw ValidationException::withMessages(['id' => trans('ruby::credentials.not_found')]);
        }

        // An unchanged (possibly deactivated) member stays valid on edit;
        // new selections require an active member (the leaves rule).
        $unchangedMember = $credential !== null && (int) $credential->document->applicant_id === (int) $data['contact_id'];
        if (! $unchangedMember && ! Contact::activeRecruit()->whereKey($data['contact_id'])->exists()) {
            throw ValidationException::withMessages(['contact_id' => trans('ruby::credentials.validation_contact_inactive')]);
        }

        // The file (a required upload on create, an optional replacement on
        // edit) lands on disk before any row is written.
        $filename = null;
        if ($request->file('file') !== null) {
            $filename = $request->file('file')->hashName();
            $request->file('file')->storeAs('r_documents', $filename, 'local');
        }

        if ($credential !== null) {
            $this->updateCredential($credential, $data, $filename);

            return response()->json(['success' => true, 'message' => trans('ruby::credentials.updated')]);
        }

        DB::transaction(function () use ($data, $filename) {
            $document = Document::create([
                'applicant_id' => $data['contact_id'],
                'title' => $data['title'],
                'filename' => $filename,
            ]);

            // The extension row takes the document's id (PK-is-FK) - one unit.
            $document->credential()->create([
                'credential_type_id' => $data['credential_type_id'],
                'starts_at' => $data['starts_at'],
                'ends_at' => $data['ends_at'] ?? null,
            ]);
        });

        return response()->json(['success' => true, 'message' => trans('ruby::credentials.created')]);
    }

    /**
     * Permanently removes a credential and its document after the explicit
     * client-side confirmation (FR-009): deleting the document cascades the
     * credential row - the unit rule (FR-007) - and the stored file follows
     * after the commit.
     */
    public function postDelete(Request $request)
    {
        $credential = Credential::with('document')->find($request->input('id'));
        if ($credential === null) {
            throw ValidationException::withMessages(['id' => trans('ruby::credentials.not_found')]);
        }

        $filename = $credential->document->filename;

        DB::transaction(fn () => $credential->document->delete());
        Storage::disk('local')->delete("r_documents/{$filename}");

        return response()->json(['success' => true, 'message' => trans('ruby::credentials.deleted')]);
    }

    /**
     * The scoped credentials feed: member, type, document title, start/end,
     * derived status - newest start first (the blade's default order). The
     * member renders even when deactivated (the F-101 notices pattern).
     */
    private function credentialsQuery()
    {
        $query = Credential::with([
            'document.applicant.contact' => fn ($contact) => $contact->withTrashed(),
        ])->select('r_credentials.*');

        // FR-014: two tiers only - manage holders see the organization-wide
        // list; everyone else sees exactly their own credentials (no
        // department tier, user decision 2026-12-15). A contactless viewer
        // without the permission holds the lowest tier: nothing visible.
        if (! request()->user()->can('manage-credentials')) {
            $ids = [request()->user()->contact?->id];
            $query->whereHas('document.applicant', fn ($applicant) => $applicant->whereKey($ids));
        }

        return $query;
    }

    /**
     * Applies the feed's filters: member name (all members within the
     * viewer's scope, including deactivated ones), credential type and
     * status (the derived states mapped to date conditions).
     */
    private function filterCredentials($query): void
    {
        \DataTablesHelper::filterByDate($query, ['r_credentials.starts_at'], false);
        $columns = \DataTablesHelper::getColumns();
        // Column keys are guarded: non-standard clients may omit some columns (F-104).
        // Empty search values arrive as null (ConvertEmptyStringsToNull).
        if (isset($columns['credential_type_id']) && ! empty($type = request("columns.{$columns['credential_type_id']}.search.value"))) {
            $query->whereIn('r_credentials.credential_type_id', (array) $type);
        }
        if (isset($columns['status']) && ! empty($status = request("columns.{$columns['status']}.search.value"))) {
            // Statuses derive from the dates (FR-004) - the filter maps them
            // back to date conditions, the pending->whereNull precedent.
            $today = now()->toDateString();
            match ($status) {
                'upcoming' => $query->whereDate('r_credentials.starts_at', '>', $today),
                'current' => $query->where(fn ($query) => $query
                    ->whereDate('r_credentials.starts_at', '<=', $today)
                    ->where(fn ($query) => $query->whereNull('r_credentials.ends_at')->orWhereDate('r_credentials.ends_at', '>=', $today))),
                'expiring' => $query
                    ->whereDate('r_credentials.starts_at', '<=', $today)
                    ->whereNotNull('r_credentials.ends_at')
                    ->whereBetween('r_credentials.ends_at', [$today, now()->addDays(30)->toDateString()]),
                'expired' => $query->whereDate('r_credentials.ends_at', '<', $today),
                default => null,
            };
        }
        if (isset($columns['document.applicant.contact.name']) && ! empty($member = trim((string) request("columns.{$columns['document.applicant.contact.name']}.search.value")))) {
            $query->whereHas('document.applicant.contact', fn ($contact) => $contact->withTrashed()->where('name', 'like', "%{$member}%"));
        }
    }

    /**
     * Edits the credential: document title, member (the file follows its
     * document - FR-008) and the credential's type/dates, with an optional
     * replacement file whose predecessor is removed only after the commit.
     */
    private function updateCredential(Credential $credential, array $data, ?string $filename): void
    {
        $document = $credential->document;
        $previous = $document->filename;

        DB::transaction(function () use ($document, $credential, $data, $filename) {
            $document->fill([
                'applicant_id' => $data['contact_id'],
                'title' => $data['title'],
                'filename' => $filename ?? $document->filename,
            ])->save();

            $credential->fill([
                'credential_type_id' => $data['credential_type_id'],
                'starts_at' => $data['starts_at'],
                'ends_at' => $data['ends_at'] ?? null,
            ])->save();
        });

        if ($filename !== null) {
            Storage::disk('local')->delete("r_documents/{$previous}");
        }
    }
}
