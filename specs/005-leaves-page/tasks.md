# Tasks: Personnel Leaves Page

**Input**: Design documents from `/specs/005-leaves-page/`

**Prerequisites**: plan.md (required), spec.md (required for user stories), research.md,
data-model.md, quickstart.md

**Tests**: Included per the project constitution (Development Workflow): new backend
behavior ships with PHPUnit tests.

**Organization**: Tasks grouped by user story. `[P]` = parallelizable (different files, no
dependencies with siblings in the same phase). `[US*]` maps to the spec's user stories.

---

## Phase 1: Setup (Shared Infrastructure)

- [ ] T001 [P] Extend `Modules/Ruby/Database/Seeders/PermissionSeeder.php`: add the
      `manage-leaves` permission (guard `web`, `Permission::firstOrCreate`) and grant it
      to `general-manager`, `hr-manager`, `hr-assistant` (mirroring the `manage-notices`
      grant, which excludes `financial-manager` and below); leave the legacy unused
      `view-leaves` row untouched.
- [ ] T002 [P] Author the page string catalogs `Modules/Ruby/resources/lang/en/leaves.php`
      and `Modules/Ruby/resources/lang/ar/leaves.php` (keep the existing `types` keys):
      page title, request button, record button, modal titles (request/record/edit),
      member/start/end labels, `statuses` map (pending/approved/rejected), withdraw
      label, delete confirmation, success messages (created/updated/deleted/approved/
      rejected/requested/withdrawn), `no_profile` error, and validation messages
      (`type`, `starts_at`, `ends_at` range, `overlap`, `contact_id` required/inactive) —
      following the `ruby::notices` key taxonomy.
- [ ] T003 [P] Complete `Modules/Ruby/App/Models/Leave.php`: fix the inert
      `$casts` list to `['starts_at' => 'date:Y-m-d', 'ends_at' => 'date:Y-m-d']`
      (preserves `Y-m-d` serialization the profile timeline renders) and add a computed
      `current` attribute (today within `starts_at`/`ends_at` → today formatted `d/m/Y`,
      else `null`) with `$appends = ['current']`; keep `contact()` and `$guarded =
      ['id']` as-is (data-model.md).

---

## Phase 2: Foundational (Blocking Prerequisites)

**⚠️ Story work (T009 onward) needs T004–T006; T007–T008 (M0) are independent of the
story track and can run in parallel with it.**

- [ ] T004 Add the leaves route group to `Modules/Ruby/routes/routes.php` inside the
      `auth + can:ruby` group: `GET /leaves` + `POST /leaves` (list + data, named
      `leaves.index`), `POST /leaves/request` + `POST /leaves/withdraw` (named, open to
      module users — ownership enforced in the controller), and `POST /leaves/create`,
      `POST /leaves/update`, `POST /leaves/approve`, `POST /leaves/reject`,
      `POST /leaves/delete` (named `leaves.create/update/approve/reject/delete`) each
      behind `->middleware('can:manage-leaves')` — the attendance-settings/notices
      pattern.
- [ ] T005 [P] Create `Modules/Ruby/App/Support/ContactVisibility.php` (the
      `Punctuality` support precedent): `ids(Contact $viewer, string $managePermission):
      ?array` returning `null` when the viewer's user holds the manage permission
      (organization-wide), else `[viewer id] ∪ [contact ids of members of the viewer's
      managed departments]` — managed departments via `Contact::managed_departments()`
      rows, members via `r_subordinates` rows with `contact_id` in those departments
      (both row shapes; never `Contact::subordinates()` — empty under the staff-form
      shape, research.md).
- [ ] T006 [P] Fix `Modules/Ruby/resources/views/master.blade.php`: give the navbar
      identity a username fallback (`auth()->user()->contact?->name` falling back to
      `auth()->user()->username`) — defense-in-depth, since contactless accounts are
      structurally prevented by FR-020 but legacy/corrupt rows must render instead of
      fataling — and add `@if(Route::is('ruby::leaves.index')) active @endif` to the
      Personnel → Leaves nav-item (the notices commit pattern).
- [ ] T007 [P] Harden `Modules/Sapphire/App/Services/AccountManager.php::provision`
      (FR-020, Sapphire-owned contract): after the existing username-taken check, refuse
      with `AccountException('contact-missing')` when `Contact::whereKey($contactId)`
      does not exist and with `AccountException('already-linked')` when the contact
      already carries a `user_id` (the re-provision vector that orphans the previous
      login); wrap the user creation and the contact link in one
      `DB::transaction`. Extend `tests/Feature/Ruby/AccountContractTest.php`: provisioning
      with a missing contact or an already-linked contact throws and leaves **no user row
      behind** (the silent bogus-id hole closes).
- [ ] T008 [P] Add the Common migration
      `Modules/Common/Database/migrations/2026_12_09_000001_add_unique_index_to_contacts_user_id.php`:
      unique index on `lc_contacts.user_id` (1:1 contact↔account; account-less NULL links
      stay unconstrained — MySQL unique semantics; the Amethyst `a_carts.user_id`
      precedent). Extend a staff test (e.g. `tests/Feature/Ruby/ContactCreateTest.php`)
      with a case asserting a second contact cannot link to the same account.

**Checkpoint**: routes live, the scope resolver and identity fallback exist, the account
contract is structurally contact-linked — story work can begin.

---

## Phase 3: User Story 1 — Review the Leaves Record (P1) 🎯 MVP

**Goal**: the scoped, filterable, paginated leaves list — member, type, status, start/end
(newest start first) — reachable from the Personnel → Leaves navbar entry, with each
viewer seeing exactly own / managed-departments' / organization records.

**Independent Test**: with leaves seeded, open `/r/leaves` as an employee, a department
manager and an HR manager; verify the columns, each filter (member, type, status, date
range — alone, combined, cleared) and the three tiers; confirm deactivated members'
records stay listed in scope.

- [ ] T009 [US1] Implement `Modules/Ruby/App/Http/Controllers/LeaveController.php`
      `getIndex`/`postIndex`: page data (active recruited members for the manage modal),
      server-side DataTables over `leavesQuery()` (eager `contact` withTrashed,
      `select('r_leaves.*')`, scope applied via `ContactVisibility::ids(viewer,
      'manage-leaves')` — `null` adds no constraint), default order by `starts_at` desc,
      and `filterLeaves` following `AttendanceController::filterAttendance` with the
      F-104 column-key guards: member text search (`whereHas('contact', withTrashed,
      name like)`), type `whereIn('type', …)` with enum `sick/casual/annual`, status
      mapping (pending → `whereNull('status')`, approved → `status = 1`, rejected →
      `status = 0`), date range via `\DataTablesHelper::filterByDate` on
      `r_leaves.starts_at`.
- [ ] T010 [US1] Create `Modules/Ruby/resources/views/leaves.blade.php` (attendance
      page anatomy): master/breadcrumb/card, `vue-datafilter` with four `dt-filter`s
      (member text, type select with localized values, status select with localized
      values, date range on `r_leaves.starts_at`), `vue-datatable` columns (member,
      type, status, starts_at, ends_at, actions) with default sort `[[3, 'desc']]`, the
      page `locale` push (types, statuses, page strings) plus a `viewer` push
      (`{id: auth()->user()->contact?->id}`), and the empty state; create the row
      actions partial `Modules/Ruby/resources/views/actions/leaves.blade.php` with the
      withdraw span and the manage spans inside `@can('manage-leaves')` (view-only page
      renders no controls).
- [ ] T011 [US1] Create `resources/js/ruby/leaves.js` page bundle (Vite auto-discovers
      it): `renderMember` (contact name, bidi-safe), `renderType` (localized label +
      `text-danger` sick / `text-warning` casual / `text-primary` annual from the locale
      push), `renderStatus` (pending `text-warning` / approved `text-success` /
      rejected `text-danger`), `renderDate` (starts_at/ends_at cells formatted `d/m/Y` —
      the module's date presentation), `renderActions` with row-conditional visibility
      (withdraw only when `row.contact_id === viewer.id && row.status === null`;
      approve/reject hidden when already in that status) — the notices.js
      renderType/renderActions pattern.
- [ ] T012 [US1] Tests `tests/Feature/Ruby/LeavePageTest.php` (StaffTestCase harness,
      hand-built DataTables payloads): the page GET renders 200 for the default
      (contactless) actor — proving the navbar username fallback (T006); columns render
      newest start first; each filter alone and combined narrows exactly within scope
      (member, type, status, date range); clear restores the viewer's full scope; the
      three tiers see exactly own / managed-departments' / organization records
      (employee, department manager, manage-permission holder); the member name filter
      never surfaces out-of-scope records; records of deactivated members remain listed
      and reachable through the name filter in scope; list routes stay 200 for users
      without `manage-leaves`; empty state for a zero-scope viewer.

**Checkpoint**: the scoped list is live and independently demoable — the dead navbar
link works.

---

## Phase 4: User Story 2 — Request a Leave (P2)

**Goal**: any member requests a leave for themselves (stored pending,
overlap-validated) and withdraws their own pending request in one action — every sign-in
identity carries a personnel profile by the account contract (FR-020), with the request
boundary refusing gracefully as defense-in-depth.

**Independent Test**: as a member request a valid leave, a same-day, a retroactive, an
inverted-range and an overlapping one — only the valid ones store as pending; withdraw
removes your pending request; a decided record shows no withdraw control.

- [ ] T013 [P] [US2] Create `Modules/Ruby/resources/views/components/modals/leave-request-form.blade.php`
      (notice-form pattern): `vue-form` posting to the `leaves.request` route with
      `vue-field`s for type (select: sick/casual/annual), start date and end date; no
      member field; inline `error()` slots.
- [ ] T014 [US2] Create `Modules/Ruby/App/Http/Requests/LeaveRequest.php`
      (NoticeRequest pattern — `authorize(): true`, route `can:` does the gating) and
      implement `postRequest` in `Modules/Ruby/App/Http/Controllers/LeaveController.php`:
      resolve the member as `$request->user()->contact()->first()` (boundary defense —
      a contactless identity, impossible per FR-020, still gets a clean 422 with
      `ruby::leaves.no_profile` instead of a failure), rules `type required
      in:sick,casual,annual`, `starts_at`/`ends_at` required dates with `ends_at
      after_or_equal:starts_at`, overlap refused when the member holds a leave with
      `status null OR 1` where `starts_at <= ends_at(new)` and `ends_at >=
      starts_at(new)` (rejected never conflicts), store with `status => null`,
      localized messages from `ruby::leaves`.
- [ ] T015 [US2] Implement `postWithdraw` in
      `Modules/Ruby/App/Http/Controllers/LeaveController.php` (route open to module
      users): load the record by `id`, verify `contact_id === viewer` AND `status IS
      NULL` — else a clean localized 422 (decided or foreign records, first-wins race);
      hard-delete; no confirmation client-side (single action). Wire the request button
      and modal plus the withdraw span in `resources/js/ruby/leaves.js` (viewer push,
      422 field errors in the active language, success toast + `dataTable.draw()`).
- [ ] T016 [US2] Tests in `tests/Feature/Ruby/LeaveLifecycleTest.php` (ad-hoc role +
      permission setup per `NoticeLifecycleTest::actingAsManager`): a valid request
      stores `status null` with the signed-in contact and appears in the feed; inverted
      range → 422 localized; overlap with own pending or approved refused, overlap with
      only a rejected leave accepted; same-day and retroactive requests accepted;
      withdraw removes an own pending record in one POST; withdraw on a decided or
      foreign record fails cleanly; a contactless user (legacy-only state, boundary
      defense) is refused with the localized `no_profile` error and nothing is stored;
      validation messages localize under an Arabic session.

**Checkpoint**: self-service requesting and withdrawal work end-to-end.

---

## Phase 5: User Story 3 — Decide, Record and Correct Leaves (P3)

**Goal**: `manage-leaves` holders approve/reject (single action, revisable), record
leaves directly (stored approved), edit member/type/dates with status and creation
preserved, and delete after confirmation; others see no controls and their direct POSTs
are refused.

**Independent Test**: as an HR manager approve a pending request, reject another,
re-approve the rejected one, record a leave for a member, edit it (status/creation
unchanged) and delete a spare record; as a regular user the manage controls are absent
and write POSTs return 403.

- [ ] T017 [P] [US3] Create `Modules/Ruby/resources/views/components/modals/leave-form.blade.php`
      (notice-form pattern): `vue-form` posting to `leaves.create`/`leaves.update`,
      `vue-field` member select2 (active recruited members; unchanged member stays a
      valid prefilled value on edit even if deactivated), type select, start/end date
      fields; edit mode prefills member/type/dates only — status and creation date are
      never form inputs.
- [ ] T018 [US3] Create `Modules/Ruby/App/Http/Requests/LeaveRecordRequest.php`
      (`contact_id` required/integer/exists among active recruited members — unchanged
      member valid on edit; `type required in:sick,casual,annual`; dates as in
      LeaveRequest; overlap rule against the target member excluding the edited
      record's own id) and implement `postCreateOrUpdate`, `postApprove`, `postReject`,
      `postDelete` in `Modules/Ruby/App/Http/Controllers/LeaveController.php`: create
      stores `status => true` (HR is the granting authority); update fills
      `contact_id/type/starts_at/ends_at` only (status and `created_at` byte-stable);
      approve/reject flip `status` with a guarded update (`whereKey(id)->where` not
      already in that status — 0 affected rows → clean localized no-op failure);
      delete hard-removes (bootbox-confirmed client-side).
- [ ] T019 [US3] Wire the manage flows in `resources/js/ruby/leaves.js`: record/edit
      modal open + submit with 422 field errors, approve/reject single-action POSTs
      with row-conditional visibility, bootbox-confirmed delete with toast +
      `dataTable.draw()` (contacts.js pattern) — manage controls render only inside the
      blade's `@can('manage-leaves')` partial.
- [ ] T020 [US3] Tests in `tests/Feature/Ruby/LeaveLifecycleTest.php`: recording stores
      `status => true` immediately; edit changes member/type/dates only (status and
      `created_at` byte-stable); approve and reject flip status immediately, re-approve
      of a rejected record works, and acting on a record already in the target status
      fails cleanly; confirmed delete removes the record; manage POSTs
      (create/update/approve/reject/delete) return 403 without `manage-leaves` while
      request/withdraw/list stay 200; overlap refused on record and edit against the
      target member; records of deactivated members remain manageable — edit keeps the
      deactivated member as a valid prefilled value, and approve/reject/delete succeed
      on their records (FR-015 + the spec's deactivated-member edge case).

**Checkpoint**: the full request → decide → record → correct lifecycle works.

---

## Phase 6: User Story 4 — Leaves Anchor the Member's Permanent Record (P4)

**Goal**: members holding any leave refuse permanent removal (deactivation offered),
and the member-profile timeline agrees with the page — approved leaves with the
current/on-leave marker.

**Independent Test**: record a leave for a member, attempt permanent removal (refused,
deactivation offered, record stays listed); open that member's profile and see the
approved-leaves timeline with the amber on-leave entry for a leave covering today.

- [ ] T021 [US4] Fix `Modules/Ruby/resources/views/components/modals/profile.blade.php`:
      the on-leave entry's tag is a typo — change `<template-entry v-if="leave.current"
      color="amber-2">` to `<timeline-entry>` (the registered component); the `current`
      data arrives from the model append (T003) through the existing
      `ContactController::getContact` eager load.
- [ ] T022 [US4] Tests in `tests/Feature/Ruby/LeaveLifecycleTest.php`: a member holding
      a leave in any status (pending, approved, rejected) refuses permanent removal
      (the live `ContactController::hasHistory` branch) with deactivation offered;
      `getContact` returns leaves with `current` populated for an approved leave
      covering today and `null` otherwise; the timeline payload carries only approved
      leaves, latest 5, agreeing with the page.

**Checkpoint**: retention and the timeline marker are proven.

---

## Phase 7: User Story 5 — One Visibility Rule Across the Personnel Pages (P5)

**Goal**: the notices and attendance pages adopt the same three-tier visibility rule
(notices own = issued or concerning; attendance own = own punches) with every other
accepted behavior unchanged; the attendance export follows the scoped feed.

**Independent Test**: open `/r/notices` and `/r/attendance` as an employee, a department
manager and a manage-permission holder — each sees exactly their tier's records on both
pages (and in an exported file), with columns, filters and management actions unchanged.

- [ ] T023 [US5] Scope `Modules/Ruby/App/Http/Controllers/NoticeController.php`:
      `noticesQuery()` applies `ContactVisibility::ids($viewer, 'manage-notices')` —
      `null` adds no constraint, else `where(author_id IN ids OR contact_id IN ids)`
      (own records = issued or concerning); no other behavior changes (filters compose
      with the scope).
- [ ] T024 [US5] Scope `Modules/Ruby/App/Http/Controllers/AttendanceController.php`:
      `attendanceQuery()` applies `ContactVisibility::ids($viewer,
      'manage-attendance-settings')` — `null` adds no constraint, else
      `whereIn('r_punches.contact_id', ids)`; the export pipeline runs the same base
      query, so it scopes automatically; no other behavior changes.
- [ ] T025 [US5] Tests `tests/Feature/Ruby/VisibilityScopeTest.php` (StaffTestCase
      harness): the three tiers on the notices feed (employee sees only records issued
      by or concerning them; department manager additionally sees managed departments'
      members' records — both recipient- and author-side; manage-permission holder sees
      all) and on the attendance feed (own punches / managed departments' members /
      all); the member name filter never surfaces out-of-scope records on either page;
      the attendance export mirrors the scoped feed (headers-only for a zero-scope
      viewer).
- [ ] T026 [US5] Update the existing scoped-feed tests for the new rule:
      `tests/Feature/Ruby/NoticePageTest.php` and `NoticeLifecycleTest.php` (grant
      `manage-notices` to the org-wide actor or use a linked viewer; add own/department
      tier assertions), and `AttendanceTestCase.php` helpers plus
      `PunctualityColumnTest.php` and `AttendanceExportTest.php` (grant
      `manage-attendance-settings` to the default actor for org-wide assertions; add
      zero-scope/own-scope cases) — coverage parity per plan.md's testing strategy.

**Checkpoint**: one visibility rule, three pages, all suites green.

---

## Phase 8: Polish & Cross-Cutting Concerns

- [ ] T027 [P] Run the full suite and Pint (`php artisan test`, `vendor/bin/pint`);
      fix any fallout — the regression guard (no EN behavior changes beyond the
      mandated scoping and the account-contract hardening).
- [ ] T028 [P] Docs branch update (constitution documentation gate): the leaves page,
      the personnel-pages visibility rule and the structural account linkage, in the
      same change or a linked follow-up commit.
- [ ] T029 Run the quickstart.md validation flow (manual/e2e EN + AR/RTL walk on the
      dockerized LEMP + Orca browser per the spec's SC-004), then mark the spec status
      accordingly.

---

## Dependencies & Execution Order

### Phase Dependencies

- **Setup (Phase 1)**: no dependencies — T001/T002/T003 are independent files.
- **Foundational (Phase 2)**: T004–T006 are the story-blocking core; T007/T008 (M0,
  structural account linkage) are independent of the story track and can run in
  parallel with it.
- **User Stories (Phases 3–7)**: depend on T004–T006.
  - US1 (P1) needs T003 (model), T005 (scope), T002 (strings).
  - US2 (P2) needs US1's page scaffold (T009–T011) for its modal/button surface.
  - US3 (P3) needs US1's scaffold + T001 (permission live in routes via T004).
  - US4 (P4) needs T003 (the `current` append); T021/T022 also want US3's ability to
    create records in tests.
  - US5 (P5) needs T005 only — it can run in parallel with US1–US4 after Phase 2.
- **Polish (Phase 8)**: after all desired stories complete.

### User Story Dependencies

- **US1 (P1)**: after Foundational — no story dependencies (MVP).
- **US2 (P2)**: builds on US1's page/controller scaffold (modal + button live there).
- **US3 (P3)**: builds on US1's scaffold + T001 permission.
- **US4 (P4)**: model append (T003) + records from US3 make it end-to-end demonstrable.
- **US5 (P5)**: independent of US1–US4 (touches only NoticeController/AttendanceController
  + tests) — parallelizable after Phase 2.

### Within Each User Story

- Models/strings before controllers; controllers before views; views before JS wiring;
  tests after implementation (house pattern — 004's tasks).

### Parallel Opportunities

- T001/T002/T003 (Phase 1) all parallel; T005/T006/T007/T008 parallel with each other.
- After Phase 2: the M0 track (T007/T008) and the US5 retrofit (T023–T026) run parallel
  to the US1→US4 track.
- Within stories: T013 ∥ T014 (modal file vs controller/request), T017 ∥ T018.

---

## Parallel Example: User Story 1

```bash
# Launch independent Phase 1/2 tasks together:
Task: "T002 lang catalogs en/ar leaves.php"
Task: "T003 Leave model completion"
Task: "T005 ContactVisibility support class"
Task: "T007 AccountManager provision hardening"
Task: "T008 Common unique account-link migration"

# After Phase 2, run the US5 retrofit in parallel with US1:
Task: "T023 scope noticesQuery in NoticeController.php"
Task: "T024 scope attendanceQuery in AttendanceController.php"
```

---

## Implementation Strategy

### MVP First (User Story 1 Only)

1. Complete Phase 1 + Phase 2 core (routes, scope resolver, model, strings, navbar).
2. Complete Phase 3 (US1): the scoped, filterable list.
3. **STOP and VALIDATE**: the dead navbar link works; three tiers verified.
4. Demo if ready.

### Incremental Delivery

1. Foundation → US1 list (MVP) → validate.
2. US2 request/withdraw → validate independently.
3. US3 decide/record/correct → validate.
4. US4 retention + timeline marker → validate.
5. US5 cross-page alignment (parallelizable from step 2) and the M0 account-contract
   track (parallelizable throughout) → full suite + polish.

---

## Notes

- `[P]` tasks = different files, no dependencies.
- `[US*]` labels map tasks to spec user stories for traceability.
- `r_leaves` stays migration-free (Principle V — the schema is the contract); the single
  schema change is the Common-owned unique account-link index (FR-020).
- Existing tenants pick up `manage-leaves` via
  `php artisan tenants:seed --class="Modules\\Ruby\\Database\\Seeders\\PermissionSeeder" --tenants=<key>`,
  and the account-link index via `php artisan module:tenants-migrate --tenants=<key>`.
- Stop at any checkpoint to validate the story independently.
- Avoid: Vue-side visibility filtering (leaks rows), `Contact::subordinates()` for
  scope resolution, status as a form input, confirming withdrawals, a reverse
  `s_users.contact_id` link (two sources of truth).
