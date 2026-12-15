# Research: Personnel Leaves Page

**Feature**: 005-leaves-page | **Date**: 2026-12-09 | **Branch**: `005-leaves-page`

## Deduction basis (schema → purpose)

`r_leaves` (ruby_base migration) reads as a leave ledger with a decision workflow:

- `contact_id` → `lc_contacts`, cascade — the member the leave concerns; the record dies
  with the member's hard deletion (contacts are soft-deleted in practice, and
  `ContactController::hasHistory()` already refuses permanent removal for members
  holding leaves — the retention rule exists and goes live with this feature)
- `type` enum(`sick`, `casual`, `annual`) — the leave class (already localized in
  `ruby::leaves.types` EN/AR and rendered by the profile timeline)
- `status` boolean **nullable** — the decision: `null` = requested (pending), `1` =
  approved, `0` = rejected. The profile timeline eager-loads `whereStatus(1)` (approved
  only), which anchors the reading; the user's clarify answer (2026-12-09) confirmed the
  request → decide workflow
- `starts_at` / `ends_at` dates + timestamps

The navbar Personnel → Leaves link exists and is dead (`master.blade.php` already lists
`ruby::leaves.*` in the active-state check — the notices commit did exactly this dance).
`ruby::words.leaves` ships in both languages. The `Leave` model already carries the
`contact()` relation and is effectively unguarded (`$guarded = ['id']`) — the model is
nearly complete as-is.

## Decision: status semantics and type vocabulary

- **Decision**: `null`/`1`/`0` = pending/approved/rejected; the three types are the
  schema's `sick`/`casual`/`annual` with "casual" covering the description's "emergency".
  No migration, no new type, no new status value.
- **Rationale**: user decisions 2026-12-09 (clarifications Q1); Principle V (schema as
  contract); the profile timeline already filters approved-only; both lang catalogs
  already label exactly these types.
- **Alternatives**: a distinct "emergency" type (enum change, breaks the schema
  contract); a `withdrawn` status value (a withdrawn pending request is simply deleted —
  an undecided request carries no history value, per clarify Q3).

## Decision: page anatomy mirrors the attendance/notices pages

- **Decision**: one master-rendered page (breadcrumb card + `vue-datafilter` +
  `vue-datatable` + action column), two blade modals (`leave-request-form` for
  self-service, `leave-form` for HR record/edit — different field sets), an
  `actions/leaves.blade.php` partial, and one page bundle `resources/js/ruby/leaves.js`
  (Vite auto-discovers `resources/js/*/*.js`).
- **Rationale**: identical list-page shape is the module's established pattern (specs
  001/002/004); reusing it means zero new generic components (Principle II) and free
  RTL/bilingual from spec 003.
- **Alternatives**: one modal with a conditional member field (mixes two permission
  surfaces in one form); a calendar view (no precedent, no filtering/pagination story).

## Decision: routing and permission gating

- **Decision**: `leaves` prefix inside the module's `auth + can:ruby` group: `GET/POST
  /` (page + data, open to module access), `POST request` and `POST withdraw` open to
  module users (ownership enforced in the controller), and `create`/`update`/`approve`/
  `reject`/`delete` behind per-route `can:manage-leaves` — the attendance-settings/
  notices pattern. The blade renders manage controls inside `@can('manage-leaves')` and
  the request control only when the viewer has a linked contact.
- **Rationale**: FR-006/FR-008/FR-012 (manage-notices precedent, user decision Q4);
  request/withdraw are self-service by design (US2), so they must not sit behind the
  manage gate; approve/reject are single actions (FR-008), not form saves.
- **Alternatives**: one `decide` route with a status parameter (two named routes read
  better and match the single-action requirement); `can:view-leaves` on the list (the
  module gates pages by `can:ruby`; the legacy `view-leaves` row stays untouched, as
  `view-notices` was in 004).
- **Seeding**: `PermissionSeeder` adds `manage-leaves` and grants it to
  `general-manager`, `hr-manager`, `hr-assistant` (exactly how `manage-notices` excludes
  `financial-manager` and below). Existing tenants re-seed via
  `php artisan tenants:seed --class="Modules\Ruby\Database\Seeders\PermissionSeeder"
  --tenants=<key>` — the command exists (stancl `tenants:seed` extends Laravel's
  SeedCommand, so `--class` overrides the configured `TenantAppSeeder`); note that the
  `module:tenants-seed` command referenced in the 004 docs does not exist.

## Decision: the three-tier visibility scope (shared helper)

- **Decision**: one server-side resolver, `Modules\Ruby\App\Support\ContactVisibility`
  (the `Punctuality` support precedent): given the viewer's contact and the page's manage
  permission name it returns `null` (viewer holds the manage permission → organization-
  wide, no constraint) or the visible contact ID set `[viewer id] ∪ [contact ids of
  members of the departments the viewer manages]`. Consumers apply it to their query:
  leaves/attendance `whereIn('contact_id', ids)`; notices `where(author_id in ids OR
  contact_id in ids)` (own records = issued or concerning). "Departments the viewer
  manages" = `managed_departments()` rows (`r_subordinates.manager_id` = viewer, both
  org-chart and staff-form row shapes); "members of a department" = `r_subordinates`
  rows with `contact_id` in those departments (again both shapes).
- **Rationale**: FR-017/FR-018 (user decision Q2) — one rule, three pages, so one shared
  implementation prevents drift; pure query logic keeps scoping server-side (DataTables
  feeds and the shared attendance export pipeline scope automatically because the export
  runs the same base query). `Contact::subordinates()` is deliberately **not** used —
  it only resolves org-chart edges and returns nothing under the staff-form row shape
  (`manager_id` + `contact_id` both set vs `manager_id` + null `contact_id`).
- **Alternatives**: per-controller ad-hoc scoping (duplicated three times); a query
  scope macro on the Contact model (Ruby policy living on a Lava entity — Principle III
  smell); SQL subqueries instead of materialized IDs (more complex for no gain at this
  scale); Vue-side filtering (leaks out-of-scope rows to the client).
- **Filter interplay**: the member name text filter (`whereHas('contact', …name
  like…`) composes with the scope — it only narrows the already-scoped query, so
  out-of-scope members can never be surfaced (spec edge case).
- **Test impact**: the default `StaffTestCase` actor (hr-manager, `ruby` only, no
  contact) drops to the lowest tier — attendance/notices tests that assert org-wide
  feeds are updated to grant the page's manage permission (or link a viewer contact),
  with explicit zero-scope/own-scope assertions added.

## Decision: requester identity (boundary) and structural account linkage

- **Decision**: `postRequest` resolves the member as the signed-in user's contact
  (`$request->user()->contact()->first()`), refusing a contactless identity with a
  localized validation error (the `no_author` pattern); the member is never a form input.
  Contactless accounts are prevented **structurally** (user decision, 2026-12-09):
  `AccountManager::provision` (Sapphire — the only production `s_users` write path; there
  is no user CRUD UI anywhere in the product) is hardened to refuse provisioning when the
  contact does not exist (`contact-missing`) or already has a linked account
  (`already-linked` — the re-provision vector that orphans the previous login), and the
  user + link are created atomically in one transaction. The 1:1 link gains a unique
  index on `lc_contacts.user_id` (Common migration; the Amethyst `a_carts.user_id
  unique()` precedent; MySQL unique allows the many NULL links of account-less contacts).
  The navbar's `auth()->user()->contact->name` keeps a username fallback and the request
  boundary keeps its refusal — defense-in-depth for legacy/corrupt rows, not an expected
  state.
- **Rationale**: FR-006 + FR-020 + the research finding that `provision` with a bogus
  contact id silently creates a contactless user today (`Contact::whereKey(999)->update()`
  affects 0 rows, nobody notices) and that nothing constrains 1:1; the same identity the
  navbar renders; the 004 author-resolution precedent.
- **Alternatives**: page-level contactless handling alone (what C3 exposed — the navbar
  still fatals before any page can "say why clearly"); a reverse `s_users.contact_id`
  NOT NULL FK (two sources of truth for one link, heavier Sapphire schema change); a
  unique index on `s_users.username` (real but out of scope — not a contactless vector).

## Decision: request, withdraw and overlap validation

- **Decision**: `LeaveRequest` rules — `type` required `in:sick,casual,annual`;
  `starts_at`/`ends_at` required dates with `ends_at after_or_equal:starts_at`; overlap
  refused when the target member (the requester for self-service, the picked member for
  HR) holds a leave with `status null OR 1` where `starts_at <= ends_at(new)` and
  `ends_at >= starts_at(new)` (excluding the edited record's own id on update); rejected
  records never conflict. Requests store `status => null`; withdrawal is a single POST
  with no confirmation that deletes the record (controller re-checks ownership +
  pending); decide/withdraw races resolve first-wins — the second action fails cleanly
  (0 affected rows → localized error, list redraws actual state).
- **Rationale**: FR-007/FR-019 + spec edge cases (same-day valid, retroactive allowed,
  rejected never blocks); comparisons run as SQL `whereDate` so no model casts are
  needed for correctness.
- **Alternatives**: an overlap check in PHP (needs hydration, no benefit); confirming
  withdrawal (reversible by re-requesting — confirmation is reserved for the
  irreversible HR delete, FR-011).

## Decision: decide, record, edit, delete

- **Decision**: `postApprove`/`postReject` flip `status` with a guarded update
  (`whereKey(id)->where(status != target)` — "not already in that status", FR-008),
  friendly no-op failure when 0 rows match; `postCreateOrUpdate` stores HR records with
  `status => true` (HR is the granting authority) and edits only
  `contact_id/type/starts_at/ends_at` (status and `created_at` byte-stable — the
  `NoticeRequest` fill pattern); `postDelete` hard-deletes after a bootbox confirmation.
  The actions partial renders manage spans inside `@can('manage-leaves')` plus a
  withdraw span; `leaves.js` shows/hides per row (withdraw only for `row.contact_id ===
  viewer.id && row.status === null`; approve/reject hidden when already in that status)
  using a `viewer` object the blade pushes.
- **Rationale**: FR-008–FR-012, FR-019; every existing form/delete flow in the module
  works this way (bootbox + toast + `dataTable.draw()`).
- **Alternatives**: status as an editable form field (breaks the single-action rule and
  provenance); soft deletes (schema has no `deleted_at`; the class is explicitly
  deletable-with-confirmation).

## Decision: model completion (no schema change)

- **Decision**: fix the inert `Leave::$casts` (`['starts_at', 'ends_at']` is a list
  without cast types, so nothing casts today) to `['starts_at' => 'date:Y-m-d',
  'ends_at' => 'date:Y-m-d']` — behavior-preserving on serialization (raw `Y-m-d`
  strings, which the profile timeline renders) while giving Carbon access; add a
  computed `current` attribute (today between `starts_at`/`ends_at` → today formatted
  `d/m/Y`, else null) with `$appends` so the profile timeline's on-leave entry gets its
  data. Nothing else: `contact()` exists, `$guarded = ['id']` suffices (writes go
  through the request layer).
- **Rationale**: FR-016/SC-007 — the timeline's `leave.current` branch is dead today
  (the eager load never selects/populates it), and the `current` entry's tag is a typo
  (`<template-entry>` — the component is `timeline-entry`, verified in
  `resources/components/timeline/`), so the fix spans model (data) + blade (tag).
- **Alternatives**: leaving the timeline dead (SC-007 requires agreement between page
  and timeline); populating `current` in the controller (duplicating logic; the append
  also feeds the page harmlessly).

## Decision: list, filters and ordering

- **Decision**: `leavesQuery()` eager-loads `contact` (withTrashed — soft-deleted
  members' rows must keep names) with `select('r_leaves.*')`; ordering via the blade's
  default DataTables sort on the `starts_at` column (desc) — newest start first
  (FR-002). `filterLeaves` follows `filterAttendance`: member text search
  (`whereHas('contact', withTrashed, name like)`) within scope, type `whereIn`, status
  select mapping pending/approved/rejected → `whereNull('status')`/`where('status',
  true)`/`where('status', false)`, date range via `\DataTablesHelper::filterByDate` on
  `r_leaves.starts_at`; one-action clear restores the viewer's full scope.
- **Rationale**: FR-002/FR-003 + the F-104 column-key guard convention; the status
  filter needs the null-mapping because pending is the absence of a value.
- **Alternatives**: a member select2 picker (heavier payload; records become
  unfilterable once a member deactivates — the 004 finding); ordering by `created_at`
  (spec fixes start-date ordering).

## Localization & RTL (inherited from 003)

- `Modules/Ruby/resources/lang/{en,ar}/leaves.php` grows from types-only to the full
  page catalog (notices.php key taxonomy): title/request/record buttons, modal titles,
  member/type/status/start/end labels, status labels (pending/approved/rejected),
  confirm_delete, created/updated/deleted/approved/rejected/requested/withdrawn
  messages, `no_profile` error, validation messages (`type`, `starts_at`, `ends_at`,
  `ends_after`, `overlap`, `contact_id`), withdraw label. `common::words` supplies
  type/created_at/actions/name; status labels live in the leaves catalog.
- `leaves.js` receives strings through the page's `locale` push (`types`, `statuses`,
  page strings) — the established `uiLocale`-free pattern; member names are bidi-safe
  via the 003 `unicode-bidi: plaintext` cell rule. The RTL sheets and switcher need
  zero page work.

## Validation & tests

- New: `LeavePageTest` (columns, filters within scope, three tiers on the leaves feed,
  no leak through the name filter, deactivated-member visibility, 200-without-permission),
  `LeaveLifecycleTest` (request/withdraw/approve/reject/record/edit/delete + overlap +
  provenance + 403s + Arabic messages), `VisibilityScopeTest` (the tiers on the notices
  and attendance pages, export scoping).
- Updated: `NoticePageTest`/`NoticeLifecycleTest` and the attendance classes
  (`AttendanceTestCase`, `PunctualityColumnTest`, `AttendanceExportTest`) — their default
  actor loses the org-wide feed under the new rule; grant the page's manage permission
  for org-wide assertions and add own/department-tier cases.
- Role setup follows the existing ad-hoc pattern (`Role::findOrCreate('hr-manager')` +
  `givePermissionTo`) — permissions are not seeded in tests.

## Gaps this feature closes

1. `Leave` model: casts fix + `current` append (plus the profile timeline tag fix).
2. `ContactVisibility` support class + `manage-leaves` permission/seed.
3. Routes + `LeaveController` + `LeaveRequest`/`LeaveRecordRequest`.
4. `leaves.blade.php` + two modals + actions partial + `leaves.js` bundle.
5. Navbar: active state + username fallback (defense-in-depth).
6. Notices/attendance query scoping (export inherits).
7. Sapphire account-contract hardening + Common unique account-link migration
   (structural account linkage, user decision 2026-12-09).
8. Tests (3 new classes, 6 updated) + tenant re-seed note + e2e RTL pass.
