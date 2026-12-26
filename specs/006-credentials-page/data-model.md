# Data Model: Staff Credentials (Visas & Residencies)

**Feature**: 006-credentials-page | **Date**: 2026-12-17

Principle V (Schema as Contract): this feature **creates** schema by explicit user
direction. One Ruby migration ships the three new tables; `r_documents` and every other
existing table are consumed exactly as designed.

## New entity: CredentialType (`r_credential_types`, Ruby-owned)

| Field | Type | Meaning | Page usage |
|-------|------|---------|-----------|
| `id` | PK, auto-increment | Type identity | form option value; `credential_type_id` filter; feed row value |
| `key` | string(32), NULL, unique | Machine identifier of the four fixed system types (`visa`, `civil-id`, `driving-license`, `educational-certificate`); NULL = tenant-defined (future feature) | identifies the protected fixed set; stable hook for badge colors; seeder idempotency key |
| `timestamps` | | Seeded/managed provenance | — |

Locale rows (`r_credential_type_locales`, the `r_degree_locales` shape):
`credential_type_id` FK cascade, `locale`(2), `name` — one name per supported language,
resolved by the Translatable package (active locale with fallback).

Seeded rows (idempotent — `firstOrCreate` on `key`, `updateOrCreate` per locale):

| key | EN | AR |
|-----|----|----|
| `visa` | Visa | تأشيرة |
| `civil-id` | Civil ID | الهوية المدنية |
| `driving-license` | Driving License | رخصة القيادة |
| `educational-certificate` | Educational Certificate | الشهادة الدراسية |

Protection: **structural** — no route, controller action or UI in this feature creates,
edits or deletes types (FR-005); the future management page must refuse mutations of
`key != null` rows. The `credential_type_id` FK on `r_credentials` is **restrict** — a
referenced type cannot be deleted at the data level either.

## New entity: Credential (`r_credentials`, Ruby-owned — extension of `r_documents`)

| Field | Type | Meaning | Page usage |
|-------|------|---------|-----------|
| `id` | unsignedInteger PK, **not auto-increment**, FK → `r_documents.id`, cascade | The credential *is* its document — one row per credential-backed document | row key; edit/delete target; created with the document in one transaction |
| `credential_type_id` | FK → `r_credential_types.id`, NOT NULL, **restrict** | The classification | form input; filter; badge label resolved per locale |
| `starts_at` | date, NOT NULL | Validity start (issue date) | form input; default list order (newest start first); status/filter input |
| `ends_at` | date, NULL | Validity end; **NULL = never expires** (educational certificates) | form input (optional); list cell (never-expires indicator); status/filter input |
| `timestamps` | | Credential-row provenance | — |

The extension pattern is `r_applicants` one level deeper: `Applicant` extends
`lc_contacts` (PK-is-FK, `$incrementing = false`); `Credential` extends `r_documents`
the same way. Deleting the document cascades the credential — the unit rule.

## Models

- **`Credential`** (`Modules\Ruby\App\Models\Credential`): `$incrementing = false`,
  `$guarded = ['id']`, `$casts = ['starts_at' => 'date:Y-m-d', 'ends_at' =>
  'date:Y-m-d']`, `$appends = ['status', 'expiring']`. Relations: `document()`
  belongsTo `Document` (id) and `type()` belongsTo `CredentialType`. Accessors:
  `status` ∈ `upcoming` / `current` / `expired`; `expiring` = current and `ends_at`
  within 30 days (never true for NULL ends).
- **`CredentialType`**: `Translatable` trait, `$translatedAttributes = ['name']`,
  `$guarded = ['id']`; a `system` concept reads as `key !== null`.
- **`CredentialTypeLocale`**: plain model, `$timestamps = false`, `$guarded = []`.
- **`Document`** (edit): gains `credential(): hasOne` — the reverse of the 1:1 (the
  `Applicant`/`Contact` pair pattern; the staff-form documents pane and the profile
  are unaffected functionally).

## Consumed entity: Document (`r_documents`, unchanged)

| Field | Used as |
|-------|---------|
| `applicant_id` | The member link (applicant id = contact id); updated on member reassignment |
| `title` | The credential's document title — form input, list column, edit target |
| `filename` | Stored file on the `local` disk under `r_documents/`; row `download_url`; deleted with the record |
| `timestamps` | `created_at` = when the credential was recorded (provenance) |

Plain documents (rows with no `r_credentials` extension) are invisible to the page and
untouched by its actions (FR-007).

## Validation rules

`CredentialRecordRequest` (create + update; behind `can:manage-credentials`):

| Field / check | Rules | Failure message |
|---------------|-------|-----------------|
| `contact_id` | required, integer | localized `ruby::credentials.validation_contact_required` |
| member active (server-side) | new selections must be active recruited members; the unchanged member stays valid on edit even if deactivated (leaves rule) | localized `ruby::credentials.validation_contact_inactive` |
| `credential_type_id` | required, integer, `exists:r_credential_types,id` | localized `ruby::credentials.validation_type` |
| `title` | required, string, max 255 | localized `ruby::credentials.validation_title` |
| `starts_at` | required, date | localized `ruby::credentials.validation_starts_at` |
| `ends_at` | nullable, date, `after_or_equal:starts_at` | localized `ruby::credentials.validation_ends_after` |
| `file` | required (create) / nullable (edit — replacement optional), `file` | localized `ruby::credentials.validation_file` |
| `id` (edit only) | required, integer, exists | controller resolves the record |

Delete carries only `id`; the controller re-checks permission (route middleware) and
existence.

## Write flows (all manage-permission only)

```text
record:  store file (hashName, r_documents/, local disk)
         └─ DB::transaction: Document::create(applicant_id, title, filename)
                              └─ Credential::create(id: document->id, type, starts_at, ends_at)

edit:    DB::transaction: document->update(title [, applicant_id if member changed])
                              credential->update(credential_type_id, starts_at, ends_at)
         [replacement file] store new → update filename → delete old file (after commit)

delete:  (bootbox-confirmed) DB::transaction: document->delete()   // FK cascade removes
                                                               the credential row
         └─ Storage::delete("r_documents/{filename}")
```

Every removal path agrees (unit rule): this page's delete, and the staff form's
`documents_removed[]` flow, both remove document + credential + stored file.

## State transitions (derived, never stored)

```text
                          starts_at > today
               ┌──────────────────────────────► [upcoming] ──(time passes)──┐
               │                                                              ▼
(recorded) ───┤                        starts_at ≤ today AND (ends_at IS NULL OR ends_at ≥ today)
               │                                                              │
               │                                   [current] ◄───────────────┘
               │                                      │
               │                    ends_at within 30 days (not NULL)
               │                                      ▼
               │                              [expiring soon]  (display state of current)
               │
               └─────── ends_at < today ─────► [expired]   (previous residency — the history trail)

edit: dates change → the row re-derives on the next read (no transition to store)
delete: permanent — document, credential and file all removed
```

Status filter → SQL mapping (FR-003/FR-004/SC-003):

| Filter value | Condition |
|--------------|-----------|
| `upcoming` | `whereDate(starts_at) > today` |
| `current` | `starts_at ≤ today AND (ends_at IS NULL OR ends_at ≥ today)` |
| `expiring` | current plus `ends_at NOT NULL AND ends_at BETWEEN today AND today+30` |
| `expired` | `ends_at < today` |

The status list column is `:orderable="false"` and `:searchable="false"` — `status` is
an appended accessor, not a stored column (ordering by it would fail). The type and
member/title columns order through real columns (the member via yajra's
eager-load auto-join, verified).

## Visibility scope mapping (FR-014 — two tiers, inlined in the controller)

| Viewer | Scope | Query |
|--------|-------|-------|
| `manage-credentials` holder (GM, HR manager, HR assistant) | organization-wide | no constraint |
| any other module user | own credentials only | `whereHas('document.applicant', id = viewer contact id)` |
| contactless viewer (legacy) without the permission | nothing | empty id set → zero rows |

No department-manager tier (user decision, 2026-12-15): a member who manages
departments but lacks the permission sees only their own credentials. The member name
filter composes with the scope (only narrows) — no out-of-scope leak, including through
filters.

## Derived page values

| Value | Source |
|-------|--------|
| Member cell | `document.applicant.contact` name (`withTrashed` — deactivated members keep names) |
| Type label + color | blade-pushed `types` map (id → name + key); colors keyed by the fixed `key` values, neutral for tenant types |
| Document title cell | `document.title` (auto-joined, orderable) |
| Date cells | `starts_at` / `ends_at` serialized `Y-m-d`, rendered `d/m/Y`; NULL end → `never_expires` indicator |
| Status cell | appended `status` + `expiring` → pushed `statuses` labels (upcoming text-info, current text-success, expiring text-warning, expired text-danger) |
| Row actions | download (in-scope viewers), edit + delete (`@can('manage-credentials')`) |
| Download URL | `document.download_url` (existing `ruby::documents.download` route, `setAppends` on the feed) |
