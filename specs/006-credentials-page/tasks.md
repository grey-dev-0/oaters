# Tasks: Staff Credentials (Visas & Residencies)

**Input**: Design documents from `/specs/006-credentials-page/`

**Prerequisites**: plan.md (required), spec.md (required for user stories), research.md,
data-model.md, quickstart.md

**Tests**: Included per the project constitution (Development Workflow): new backend
behavior ships with PHPUnit tests.

**Organization**: Tasks grouped by user story. `[P]` = parallelizable (different files, no
dependencies with siblings in the same phase). `[US*]` maps to the spec's user stories.

---

## Phase 1: Setup (Shared Infrastructure)

- [x] T001 [P] Add the Ruby migration
      `Modules/Ruby/Database/migrations/2026_12_17_000001_create_credentials_tables.php`
      (data-model.md): `r_credential_types` (id increments, `key` string(32) nullable
      unique, timestamps), `r_credential_type_locales` (id increments,
      `credential_type_id` FK → types **cascade**, `locale`(2), `name`), and
      `r_credentials` (`id` unsignedInteger primary **not auto-increment** FK →
      `r_documents.id` **cascade**; `credential_type_id` FK → types NOT NULL
      **restrict**; `starts_at` date NOT NULL; `ends_at` date nullable = never
      expires; timestamps) — the user's extension design on the `r_applicants`
      precedent. Reverses in `down()` in dependency order.
- [x] T002 [P] Create the models per data-model.md: `CredentialType` (Translatable,
      `$translatedAttributes = ['name']`, `$guarded = ['id']`), `CredentialTypeLocale`
      (`$timestamps = false`, `$guarded = []`), and `Credential` (`$incrementing =
      false`, `$guarded = ['id']`, casts `starts_at`/`ends_at` `date:Y-m-d`, `$appends
      = ['status', 'expiring']`, relations `document()` belongsTo Document by id and
      `type()` belongsTo CredentialType; accessors: `status` ∈ upcoming/current/expired
      from the dates, `expiring` = current with a non-null end within 30 days). Add
      `credential(): hasOne` to `Modules/Ruby/App/Models/Document.php` (the 1:1
      reverse — the `Applicant`/`Contact` pair pattern).
- [x] T003 [P] Author `Modules/Ruby/Database/Seeders/CredentialTypeSeeder.php`
      (research.md): seed the four fixed types **idempotently** —
      `CredentialType::firstOrCreate(['key' => …])` + `updateOrCreate` per locale —
      with EN/AR names: visa/تأشيرة, civil-id/الهوية المدنية, driving-license/رخصة
      القيادة, educational-certificate/الشهادة الدراسية (the `DegreeSeeder`
      translatable shape with the `PermissionSeeder` idempotency discipline).
- [x] T004 [P] Extend `Modules/Ruby/Database/Seeders/PermissionSeeder.php`: add the
      `manage-credentials` permission (guard `web`, `Permission::firstOrCreate`) and
      mirror the `manage-notices`/`manage-leaves` distribution — granted through the
      full permission list to general-manager / hr-manager / hr-assistant, excluded
      via the `whereNotIn` lists of financial-manager and accountant (director,
      team-lead and employee keep the read tier only).
- [x] T005 [P] Author the page string catalogs
      `Modules/Ruby/resources/lang/{en,ar}/credentials.php` (the `ruby::leaves`
      taxonomy): page title, record button, modal titles (record/edit), member,
      document title, type, status, start/end labels, `statuses` map
      (upcoming/current/expiring/expired), `never_expires`, download label,
      `confirm_delete`, success messages (created/updated/deleted), and validation
      messages (contact required/inactive, type, title, file, starts_at,
      ends_after). Replace the `visas` word with `credentials` in
      `Modules/Ruby/resources/lang/{en,ar}/words.php` (Credentials /
      المستندات الرسمية).

---

## Phase 2: Foundational (Page Skeleton)

**⚠️ Story work (T009 onward) needs T006–T008; T003–T005 feed them and are
independent of each other.**

- [x] T006 Add the credentials route group to `Modules/Ruby/routes/routes.php` inside
      the `auth + can:ruby` group: `GET /credentials` + `POST /credentials` (page +
      data, named `credentials.index` — the feed scopes itself per FR-014), and
      `POST /credentials/create`, `POST /credentials/update`, `POST
      /credentials/delete` each behind `->middleware('can:manage-credentials')` and
      named `credentials.create/update/delete` — the notices/leaves pattern. No new
      download route (the existing `ruby::documents.download` serves the files).
- [x] T007 Create `Modules/Ruby/App/Http/Controllers/CredentialController.php`:
      `getIndex` (members = `Contact::activeRecruit()->orderBy('name')->pluck('name',
      'id')`; types = resolved per active locale for the modal options and the JS
      push) and `postIndex` — the scoped DataTables feed per data-model.md:
      `Credential::with(['document.applicant.contact' => withTrashed])->select('
      r_credentials.*')`, the **two-tier scope inlined** (manage holders
      unconstrained; everyone else `whereHas('document.applicant', id = viewer
      contact id)`; contactless non-holders → zero rows), `addColumn('actions',
      ruby::actions.credentials)`, each row's document
      `setAppends(['download_url'])` applied **per-row through the feed** (an
      `editColumn` — never a global `Document::$appends`, which would change every
      serialization of the model), and the filters — member name
      (`document.applicant.contact.name` key, whereHas withTrashed like), type
      (`whereIn('credential_type_id')`), status (four-value SQL date mapping:
      upcoming/current/expiring/expired), start-date range via
      `\DataTablesHelper::filterByDate` on `r_credentials.starts_at` — with the
      F-104 column-key guard convention.
- [x] T008 Fix `Modules/Ruby/resources/views/master.blade.php`: re-point the Personnel
      nav entry from `r/visas` to `r/credentials` with `trans('ruby::words.
      credentials')`, and replace `ruby::visas.*` with `ruby::credentials.*` in the
      Personnel active-state `Route::is` list (the leaves/notices commit pattern).

---

## Phase 3: US1 — Review the Credentials Record (P1)

- [x] T009 [P] Author `Modules/Ruby/resources/views/credentials.blade.php` on the
      leaves anatomy: breadcrumb + card (color per the module palette) with the
      Record toolbar button inside `@can('manage-credentials')`; `vue-datafilter`
      with member (text, name `document.applicant.contact.name`), type (select,
      name **`credential_type_id`** — the dt-filter and its dt-column MUST share
      this exact key, the stored column, for the F-104-guarded filter to bind;
      options from the types), status (select — upcoming/current/expiring/expired)
      and start-date (date) filters; `vue-datatable` (default sort `[[3, 'desc']]` —
      newest start first) with columns member (`document.applicant.contact.name`),
      type (`credential_type_id`, renderType), document title (`document.title`),
      start, end (render with the never-expires indicator), status (**`:orderable=
      "false"`** and `:searchable="false"` — an appended attribute, not a stored
      column) and actions; the `credential-form` modal mounted inside `@can`;
      the scripts push (`viewer`, `locale` with `credentials`/`types`/`statuses`
      maps — types as id → {name, key}).
- [x] T010 [P] Author `Modules/Ruby/resources/views/actions/credentials.blade.php`:
      the actions partial (vue-template) — a download span (title tooltip, wired to
      `downloadCredential`, visible for every in-scope row) plus edit and delete
      spans inside `@can('manage-credentials')`; `ml-2` spacing, the PR #7
      convention.
- [x] T011 Create `resources/js/ruby/credentials.js` on the `leaves.js` skeleton:
      renderers — member (bidi-safe, unassigned fallback), type badge (label from
      the pushed `types` map by `credential_type_id`, color class keyed by the type
      `key` with a neutral default), document title (escaped), start/end dates
      (`DD/MM/YYYY`, NULL end → `never_expires` muted span), status (label + color
      from `status`/`expiring` — upcoming text-info, current text-success, expiring
      text-warning, expired text-danger); `submit` (form → toast → `dataTable.draw()`)
      for the record/edit modal; `recordCredential` / `editCredential` (row prefill —
      member select2 unchanged-member option injection, type, title, dates; the file
      field starts empty on edit — replacement only); `deleteCredential` (bootbox
      `confirm_delete` → runAction); `downloadCredential` (window.location to the
      row's `document.download_url`); `renderActions` wiring (renderVueTemplate with
      the handlers — no row-conditional toggling needed: visibility is blade-`@can`
      and scope driven).
- [x] T012 Create `tests/Feature/Ruby/CredentialPageTest.php` (seed types via the
      seeder; the staff harness): the list renders member/type/title/start/end/
      status newest-start-first; each filter alone and combined (member, type,
      status incl. the expiring-soon and never-expires semantics) narrows exactly
      within scope; the two tiers — plain member sees exactly own rows read-only,
      department manager **without** the permission sees exactly own (the
      no-department-tier rule), manage holder sees organization-wide, contactless
      non-holder sees the empty state; the member filter never surfaces out-of-scope
      rows; deactivated members' credentials stay listed with names; manage POSTs
      return 403 without the permission while the page and feed stay open to every
      module user; a plain document (no credential) of an in-scope member never
      appears in the feed — FR-007's negative boundary.

---

## Phase 4: US2 — Record a Credential (P2)

- [x] T013 Create `Modules/Ruby/App/Http/Requests/CredentialRecordRequest.php`
      (data-model.md rules): `contact_id` required integer (active-member and
      unchanged-member checks in the controller — the leaves rule),
      `credential_type_id` required exists, `title` required string max 255,
      `starts_at` required date, `ends_at` nullable date after_or_equal, `file`
      required-on-create / nullable-on-edit (the `file` rule, ContactRequest
      documents pattern) — every message localized from `ruby::credentials`.
- [x] T014 Implement `CredentialController::postCreateOrUpdate` (research.md write
      flows): create = store the upload first (`store('r_documents', 'local')` →
      hashName) then `DB::transaction` { Document::create(applicant_id = member id,
      title, filename); Credential::create(id = document->id, type, starts_at,
      ends_at) } → localized "created" toast; respond with `success` + message JSON.
      The member resolution: new selections restricted to
      `Contact::activeRecruit()`, the unchanged member valid even if deactivated.
- [x] T015 Author `Modules/Ruby/resources/views/components/modals/credential-form.blade.php`
      (used for record **and** edit — one field set): hidden `id` on edit; member
      select2 (options from `$members`, the leaves modal pattern), type select
      (options from the resolved types), document title text, start/end date
      fields (daterangepicker single-date, the leaves fields), and a `vue-field
      type="file"` document upload (multipart handled by `vue-form`'s `hasFiles`);
      footer cancel/save — `vue-form` action points to create or update.
- [x] T016 Wire the JS of T011's submit path (record button → modal reset → submit;
      validation errors render per-field in the active language; success → toast +
      redraw) — completes with T009/T015 mounting.
- [x] T017 Extend `tests/Feature/Ruby/CredentialLifecycleTest.php` (new class):
      recording a valid credential (with `sampleDocument()` + `Storage::fake`) stores
      the file on `r_documents/{filename}` and both rows as one unit (credential id =
      document id) and lists the row with derived status; never-expires (null end)
      stores and reads current with the indicator; inverted range, missing member/
      type/title/file/start refuse with localized 422s (Arabic session for one);
      a second manage holder records for any active member; inactive member
      selection refused (unchanged member on edit allowed — T019 exercises it);
      two overlapping same-type credentials of one member both store and both read
      current (the deliberate no-uniqueness decision, spec edge case); a same-day
      start/end (one-day validity) credential stores and reads current.

---

## Phase 5: US3 — Maintain the Credential History (P3)

- [x] T018 Implement the edit path of `postCreateOrUpdate`: `DB::transaction` {
      document title (+ `applicant_id` when the member changes — the file follows
      its document); credential type/dates } — with an optional replacement file:
      store new → update filename in the transaction → delete the old file after
      commit; metadata-only edits leave the stored file untouched; status re-derives
      on the next read; localized "updated" toast.
- [x] T019 Implement `CredentialController::postDelete`: load the credential with
      its document, `DB::transaction { document->delete() }` (the FK cascade removes
      the credential row — the unit rule) then `Storage::disk('local')->delete(
      "r_documents/{filename}")`; localized "deleted" response. Confirm the
      staff-form `documents_removed[]` path cascades identically (no code change —
      an interplay test in T021).
- [x] T020 Complete the JS actions from T011: edit prefill (member/type/title/dates
      from the row; the file field empty — replacement only), bootbox-confirmed
      delete, download via the row's `document.download_url` — verified live in the
      quickstart walk.
- [x] T021 Extend `CredentialLifecycleTest.php`: edit re-derives status (end moved
      to the past → expired); metadata-only edit preserves the stored file
      (`Storage::assertExists`); file replacement swaps the stored file and removes
      the old; member reassignment updates the document's applicant (row moves to
      the new member's scope); delete removes credential + document + file while a
      plain document of the same member survives (the unit rule); the row's
      `download_url` streams the stored file (200 with the file's content
      disposition); removing a credential-backed document through the staff form's
      `documents_removed[]` removes its credential too (the interplay guarantee);
      member holding a credential refuses permanent removal (the retention
      regression guard, FR-015).

---

## Phase 6: US4 — Guarantees and Wrap-Up

- [x] T022 Create `tests/Feature/Ruby/CredentialTypeTest.php`: the seeder creates
      exactly the four keyed types with EN/AR locale names; re-running the seeder
      creates no duplicates (idempotency — the tenant re-seed guarantee); no route
      exists that mutates credential types (structural protection, FR-005) — assert
      the routes table carries no type-write route.
- [x] T023 Run the full suite (`php artisan test`) and Pint on every touched file;
      fix regressions until green (expected: 133 existing + the new classes).
- [x] T024 Run the quickstart.md validation flow (manual/e2e EN + AR/RTL walk on the
      dockerized LEMP + Orca browser — the two tiers, the record/edit/delete/
      download flows, statuses incl. expiring-soon and never-expires, deactivated
      members, retention refusal), then mark the spec status accordingly
      (`specs/006-credentials-page/spec.md`).

---

## Phase 7: Convergence

- [x] T025 Remove the unused `CredentialType::getSystemAttribute()` accessor, or
      consume it where the fixed set's system-ness is asserted
      (`CredentialTypeTest`) — nothing reads `->system` today; tests and the
      page badge colors read the `key` column directly, and unused options
      must be justified or dropped per Constitution VI (unrequested).
