# Data Model: Personnel Leaves Page

**Feature**: 005-leaves-page | **Date**: 2026-12-09

Principle V (Schema as Contract): **no `r_leaves` migration**. The `r_leaves` schema is the contract
of record and is consumed exactly as designed; the feature's single schema change is the
Common-owned unique account-link index (see "Account linkage" below).

## Consumed entity: Leave (`r_leaves`, Ruby-owned)

| Field | Type | Meaning | Page usage |
|-------|------|---------|-----------|
| `id` | PK | Record identity | row key; edit/delete/approve/reject/withdraw target |
| `contact_id` | FK → `lc_contacts`, NOT NULL, cascade | Member the leave concerns | auto-set from the signed-in contact (requests) or picked from active members (HR records); rendered in list; member filter; visibility scope column |
| `type` | enum `sick` / `casual` / `annual` | Leave class ("casual" covers the description's "emergency") | form input (request/record/edit); filter; colored localized label |
| `status` | boolean, NULL | Decision: `null` = pending request, `1` = approved, `0` = rejected | set by request (`null`), approve (`1`), reject (`0`), HR record (`1`); rendered as localized status; filter (null/1/0 mapping); overlap rule input |
| `starts_at` | date | Leave start | form input; list order (newest start first); date-range filter; overlap rule input; `current` marker input |
| `ends_at` | date | Leave end (`>= starts_at`) | form input; list cell; overlap rule input; `current` marker input |
| `created_at` | timestamp | Record creation | immutable on edit (provenance) |

## Model changes (no `r_leaves` schema change)

- `Modules\Ruby\App\Models\Leave`: fix the inert `$casts` list to
  `['starts_at' => 'date:Y-m-d', 'ends_at' => 'date:Y-m-d']` (behavior-preserving
  serialization, Carbon access); add a computed `current` attribute (today within
  `starts_at`/`ends_at` → today formatted `d/m/Y`, else `null`) and `$appends =
  ['current']` so the member-profile timeline's on-leave entry receives its data (the
  blade branch exists but is never fed). `contact()` and `$guarded = ['id']` already
  stand — no other model work.

## Account linkage (structural guarantee — cross-module, FR-020)

- **Sapphire contract** (`Modules\Sapphire\App\Services\AccountManager::provision`):
  refuse when the contact id does not exist (`contact-missing`) or already carries a
  linked account (`already-linked`); create the user and set the contact link inside one
  transaction. This closes the silent hole where a bogus contact id leaves a freshly
  created user unlinked.
- **Common migration**: unique index on `lc_contacts.user_id` — at most one contact per
  account (1:1); account-less contacts (NULL links) remain unconstrained (MySQL unique
  semantics). `r_leaves` is untouched.

## Validation rules

`LeaveRequest` (self-service request; the member is the signed-in contact, never an input):

| Field / check | Rules | Failure message |
|---------------|-------|-----------------|
| `type` | required, `in:sick,casual,annual` | localized `ruby::leaves.validation_type` |
| `starts_at` | required, date | localized `ruby::leaves.validation_starts_at` |
| `ends_at` | required, date, `after_or_equal:starts_at` | localized `ruby::leaves.validation_ends_at` |
| requester profile (server-side) | signed-in user must have a linked contact | localized `ruby::leaves.no_profile` |
| overlap (server-side) | target member holds no leave with `status null OR 1` overlapping the range | localized `ruby::leaves.validation_overlap` |

`LeaveRecordRequest` (HR create/update; behind `can:manage-leaves`):

| Field / check | Rules | Failure message |
|---------------|-------|-----------------|
| `contact_id` | required, integer, exists among active recruited members (unchanged member stays valid on edit even if deactivated — 004 pattern) | localized `ruby::leaves.validation_contact_*` |
| `type` / `starts_at` / `ends_at` | as above | as above |
| overlap (server-side) | same rule against the **target** member, excluding the edited record's own id | localized |

Overlap SQL (per target member, range `[s, e]`):

```sql
status IS NULL OR status = 1        -- pending or approved; rejected never conflicts
AND starts_at <= e AND ends_at >= s -- ranges intersect
AND id != <edited id>               -- on update only
```

Withdraw / approve / reject / delete carry only `id` (no request class); the controller
re-checks ownership and state:

- withdraw: `contact_id = viewer` AND `status IS NULL` — else clean localized failure
- approve/reject: record not already in that status (guarded update, first-wins)
- delete: manage permission only, bootbox-confirmed client-side

## State transitions

```text
(nonexistent)
   │ request (member self-service; status = null)
   ▼
[pending] ──approve──▶ [approved] ──reject──▶ [rejected]   (decisions revisable both
   │                     ▲    └──approve───────▲            ways until deleted)
   │ withdraw (own, single action, no confirm)
   ▼
(deleted)

HR record (create) ──────────▶ [approved]     (HR is the granting authority)
edit: member/type/dates only; status + created_at immutable
delete: manage-permission holders, confirmed, hard (no soft-delete column)
```

Lifecycle anchors (existing rules, exercised by this feature):

- Member holding leaves (any status) → permanent removal refused
  (`ContactController::hasHistory` — `leaves()->exists()` branch), deactivation offered;
  records stay listed for viewers whose scope includes the member.
- Member hard-removed through any future path → leaves cascade away with the contact
  (schema decision; `contact_id` is NOT NULL, so no unassigned rows).
- Member profile timeline: approved-only, latest 5 by `id desc`, with the `current`
  on-leave marker (model append) — agrees with the page (FR-016/SC-007).

## Visibility scope mapping (FR-017/FR-018)

Resolver: `Modules\Ruby\App\Support\ContactVisibility::ids(Contact $viewer, string
$managePermission): ?array` — `null` = organization-wide (viewer holds the manage
permission); otherwise `[viewer id] ∪ [contact ids of members of the viewer's managed
departments]` (both `r_subordinates` row shapes: org-chart edges and staff-form rows).

| Page | Own records | Scope column(s) | Organization-wide tier |
|------|-------------|------------------|------------------------|
| Leaves | `contact_id` | `where contact_id IN ids` | `manage-leaves` holders |
| Notices | `author_id` OR `contact_id` | `where (author_id IN ids OR contact_id IN ids)` | `manage-notices` holders |
| Attendance | `contact_id` (punches) | `where contact_id IN ids` | `manage-attendance-settings` holders (export inherits — shared pipeline) |

The member name text filter composes with the scope (it only narrows the scoped query);
no other page behavior changes.

## Derived page values

| Value | Source |
|-------|--------|
| Member cell | `contact` name (withTrashed — soft-deleted members keep names) |
| Type labels + colors | `ruby::leaves.types` catalogs; `text-danger` (sick) / `text-warning` (casual) / `text-primary` (annual) |
| Status labels + colors | `ruby::leaves.statuses` (pending/approved/rejected); `text-warning` / `text-success` / `text-danger` |
| Status filter mapping | pending → `whereNull('status')`, approved → `status = 1`, rejected → `status = 0` |
| Row actions | viewer-conditional: withdraw (own + pending), approve/reject (manage, not already in status), edit/delete (manage) |
| Date cells | raw `Y-m-d` serialization; list cells render `d/m/Y` via the page bundle's `renderDate` |
| Viewer push | `viewer = {id: contact?->id}` from the blade for JS row-conditional actions |
