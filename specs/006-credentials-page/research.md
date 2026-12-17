# Research: Staff Credentials (Visas & Residencies)

**Feature**: 006-credentials-page | **Date**: 2026-12-17 | **Branch**: `006-credentials-page`

## Deduction basis (entities → design)

No visa/residency structure exists anywhere (verified: no `r_visas` in the Ruby base
migration, no such table on any tenant database, no visa vocabulary beyond a nav word).
The user corrected the feature description in-session and mandated the data design,
which formalizes cleanly against three existing precedents:

- **`r_documents`** (Ruby): `applicant_id` FK → `r_applicants`, `title`, `filename`,
  timestamps — a member's stored file. The upload conventions exist end-to-end: the
  staff form's documents pane posts `documents[]` + `document_new_titles[]` +
  `documents_removed[]`; `ContactRequest` validates them and stores each file on the
  `local` disk under `r_documents/{hashName()}`; `DocumentController@getDocument`
  streams `r_documents/{filename}` through the `ruby::documents.download` route; the
  member profile exposes each document's `download_url` (the `setAppends` pattern).
  This feature adds credential metadata *beside* that contract, never replacing it.
- **`r_applicants`** (Ruby): `unsignedInteger('id')->primary()` + FK → `lc_contacts` —
  a one-to-one extension table whose non-auto-increment primary key is the foreign key
  to its base row (`Applicant::$incrementing = false`). The user's credentials design
  reuses exactly this shape one level deeper: `r_credentials.id` is the document's id.
- **`r_degrees` + `r_degree_locales`** (Ruby): the translatable entity pattern
  (`astrotomic/laravel-translatable`: `Degree::$translatedAttributes = ['name']`,
  locale rows `degree_id`/`locale`/`name`, seeded as
  `Degree::create(['en' => ['name' => …], 'ar' => ['name' => …]])`). Credential types
  copy this shape and add the minimal domain attribute the fixed set needs (below).

The navbar already links "Visas" under Personnel — dead, `ruby::visas.*` already listed
in the active-state check, `ruby::words.visas` shipped in both languages. The page is
delivered as the re-labeled Credentials entry (user decision, 2026-12-17).

## Decision: schema — one Ruby migration, three tables

- **Decision**: `r_credential_types` (`id` increments, `key` string(32) nullable
  unique, timestamps), `r_credential_type_locales` (`credential_type_id` FK cascade,
  `locale`(2), `name` — the degree shape), `r_credentials` (`id` unsignedInteger
  primary **not auto-increment**, FK → `r_documents.id` cascade; `credential_type_id`
  FK → `r_credential_types.id` **restrict**; `starts_at` date; `ends_at` date nullable
  = never expires; timestamps).
- **Rationale**: the user's design verbatim ("credential's `id` primary key column
  isn't auto increment and also serves as a foreign key to the related document"; "an
  auxiliary table beside `r_documents`"; "columns like `type`, `expires_at`") mapped
  onto the `r_applicants` precedent; Principle V (schema changes ship as module
  migrations with the models in the same change); `restrict` on the type FK means a
  referenced type can never be orphaned away (the future management page will refuse
  deletions of used types for the same reason); the validity window carries both ends
  because the user's residency story ("current and previous, each start / end date")
  needs the start, while "expires_at" alone cannot express current-ness.
- **The `key` column**: `visa` / `civil-id` / `driving-license` /
  `educational-certificate` for the four fixed types, null for future tenant-defined
  ones. One nullable-unique column earns its place three ways: (a) it identifies the
  protected fixed set robustly (ids are per-tenant autoincrements; names are
  translatable — neither is stable), (b) it gives the page a stable hook for badge
  colors/icons keyed by machine name, (c) future features (the types-management page,
  expiry rules) can address the fixed types by key. Domain attributes on a seeded
  translatable entity are precedented (`lc_measurement_units` carries
  `type`/`base_unit`/`factor`).
- **Alternatives**: a `system` boolean instead of `key` (protects but identifies
  nothing — colors and tests would key on unstable ids); storing `status` (invites
  drift — statuses are date-derived, see below); an `r_credential_documents` pivot
  (many-to-many for a user-mandated one-to-one); credentials as columns on
  `r_documents` (pollutes the generic contract with HR-only meaning and cannot host
  the per-type dimension).

## Decision: fixed types — idempotent translatable seeding, structural protection

- **Decision**: `CredentialTypeSeeder` seeds the four keyed types with
  `firstOrCreate(['key' => …])` + `updateOrCreate` per locale (EN/AR names), so
  existing tenants re-seed safely (the `PermissionSeeder` idempotency pattern, not the
  create-only `DegreeSeeder` shape). Protection is **structural**: no route, controller
  action or UI exists that creates, edits or deletes types — the only mutation path is
  a future management page that must respect the `key != null` fixed set. Tests assert
  the fixed set's existence, bilingual names and seeder re-runnability.
- **Rationale**: FR-005 (fixed, localized, protected, extensible) + Principle IV's
  non-editable seeded records (measurement units precedent) + YAGNI (the management
  page is a declared future feature, not this one).
- **Names**: Visa/تأشيرة, Civil ID/الهوية المدنية, Driving License/رخصة القيادة,
  Educational Certificate/الشهادة الدراسية.

## Decision: page anatomy mirrors the leaves page, minus the workflow

- **Decision**: one master-rendered page (breadcrumb card + `vue-datafilter` +
  `vue-datatable` + actions column), **one** blade modal (`credential-form`, used for
  record and edit — the field set is identical, unlike leaves' request/record split),
  an `actions/credentials.blade.php` partial, one page bundle
  `resources/js/ruby/credentials.js`. Toolbar: a single Record button inside
  `@can('manage-credentials')` — no self-service request flow exists to mirror.
- **Rationale**: the established list-page shape (specs 001/002/004/005) buys free
  RTL/bilingual, pagination and the filter/table machinery; credentials have no
  request/decide lifecycle (the manage holder is the recorder), so one modal suffices.
- **Alternatives**: a request/queue workflow (not in the spec — HR-authoritative
  recording is the clarified model); a per-member detail page (the list + filters
  already answer "who expires when").

## Decision: routing and permission gating

- **Decision**: `credentials` prefix inside the module's `auth + can:ruby` group:
  `GET/POST /` (page + data, named `credentials.index` — open to module access, the
  feed itself scoped by FR-014) and `POST create`, `POST update`, `POST delete` each
  behind `->middleware('can:manage-credentials')` — the notices/leaves pattern.
  Download needs no new route: the row's `download_url` (the existing
  `ruby::documents.download` route, `Document::getDownloadUrlAttribute`) serves the
  stored file, and only in-scope rows carry it (the feed serializes the document with
  `setAppends(['download_url'])`, the profile's pattern).
- **Rationale**: FR-006/FR-008/FR-009/FR-012; the `documents.download` route is the
  single established file-serving surface (hash filenames, module-gated) — a second
  one would duplicate it for zero gain.
- **Seeding**: `PermissionSeeder` adds `manage-credentials` and mirrors the
  `manage-notices`/`manage-leaves` distribution — granted through the full
  `$permissions` list to `general-manager`, `hr-manager`, `hr-assistant`; excluded via
  the `whereNotIn` lists of `financial-manager` and `accountant`; `director`,
  `team-lead` and `employee` keep view-tier access only (they can read their own — the
  two-tier rule — but never write).

## Decision: the two-tier visibility scope (inline, not the shared helper)

- **Decision**: the feed's scope is **inlined in the controller** — holders of
  `manage-credentials` get the unconstrained organization-wide query; everyone else is
  constrained to their own contact id (`whereHas('document.applicant', whereKey(ids))`
  with a single-element set, or an empty set for a contactless viewer → zero rows,
  never "no scope"). No department-manager tier exists: a member managing departments
  but lacking the permission sees exactly their own credentials (user decision,
  2026-12-15 — deliberately narrower than leaves/notices/attendance).
- **Rationale**: FR-014 (clarified); the rule is two lines with a single consumer, so
  a helper would be ceremony — `ContactVisibility` stays the home of the three-tier
  rule that does **not** apply here, and reusing its `ids()` would wrongly union
  managed-department members. The member name filter composes with the scope exactly
  as on the sibling pages (it only narrows the scoped query — no leak, spec edge case).
- **Alternatives**: a `ContactVisibility::ownOrAll()` sibling method (one consumer,
  no drift risk — YAGNI); scoping in JS (leaks rows); no scoping (the page would
  expose every member's civil IDs to every user — precisely what the user excluded).

## Decision: derived statuses — accessors for rows, SQL conditions for filters

- **Decision**: `Credential` appends two computed attributes: `status`
  (`upcoming` when `starts_at > today`; else `current` when `ends_at` is null or
  `>= today`; else `expired`) and `expiring` (current and `ends_at` within the next 30
  days). The JS renders the status cell from these (label + color; the expiring flag
  overrides the current label) and the ends-at cell renders the never-expires
  indicator when `ends_at` is null. The **status filter** maps its four values to SQL
  on the stored dates (the pending→`whereNull` precedent): upcoming →
  `whereDate(starts_at) > today`; current → `starts_at <= today AND (ends_at IS NULL
  OR ends_at >= today)`; expiring → current plus `ends_at BETWEEN today AND today+30`;
  expired → `ends_at < today`. The status column is `:orderable="false"` and
  `:searchable="false"` (an appended attribute is not a stored column — yajra would
  order by a non-stored column and fail).
- **Rationale**: FR-002/FR-004/SC-003; deriving (never storing) status keeps the
  record and its display from drifting when time passes; filter conditions live in SQL
  where the feed already filters.
- **Alternatives**: a stored status column (must be recomputed by a cron — drift);
  computing status in JS only (the filter still needs SQL; one derivation is better
  than two — the accessor feeds both the cell and the tests).

## Decision: relation-column mechanics (verified against the live engine)

- **Decision**: the feed eager-loads the member chain
  (`document.applicant.contact`, `withTrashed` on the contact — deactivated members
  keep names, the F-101/leaves pattern) and serializes the document with
  `setAppends(['download_url'])`. The member column is named
  `document.applicant.contact.name` and the document-title column `document.title`;
  both stay orderable because yajra's Eloquent engine **auto-joins eager-loaded
  relations for ordering** (`EloquentDataTable::resolveRelationColumn` →
  `joinEagerLoadedColumn` — verified empirically on the live leaves feed: ordering by
  `contact.name` returns 200 with correct alphabetical asc/desc results; the BelongsTo
  case is handled, so the three-hop chain works). The type column orders by
  `credential_type_id` (a real column — harmless, ids follow the seeded order).
- **Rationale**: this is exactly how the sibling pages already order by member; the
  nested path adds hops, not mechanics. Global search stays scoped to real columns.
- **Alternatives**: joining everything manually (yajra does it on demand);
  denormalizing member name onto the credential (drifts on rename; the schema stays
  normalized per the user's design).

## Decision: record, edit, delete — one unit, transactional

- **Decision**: `CredentialRecordRequest` (one class for create + edit, the
  `ContactRequest` shape) validates: `contact_id` required (new selections restricted
  to active recruited members in the controller — the unchanged member stays valid on
  edit even if deactivated, the leaves rule); `credential_type_id` required
  `exists:r_credential_types`; `title` required string max 255 (stored on the
  document); `starts_at` required date; `ends_at` nullable date
  `after_or_equal:starts_at`; `file` required-on-create, nullable-on-edit (`file`
  validation, the `ContactRequest` documents rule — size/type governed by the
  platform's existing limits). **Create** stores the uploaded file first
  (`store('r_documents', 'local')` → hashName), then wraps the document + credential
  inserts in one `DB::transaction` (a failed transaction can orphan a harmless file;
  the reverse order — the `ContactRequest` shape — can orphan a row pointing at no
  file). **Edit** updates the document title and the credential fields in one
  transaction; a replacement file stores first, updates the filename, and deletes the
  old file after commit (the original survives metadata-only edits untouched). An edit
  that changes the member updates the document's `applicant_id` to the target member
  (their applicant id equals their contact id) inside the same transaction — the file
  follows its document, exactly as the unit rule dictates.
- **Rationale**: FR-006/FR-008/FR-011 and the credential-is-the-document unit rule
  (FR-007); the applicant row exists by definition for active members
  (`activeRecruit` = applicant with `recruited_at`), so no applicant bootstrap is
  needed. **Member correction mirrors leaves**: an edit may move the credential to a
  different member — new selections restricted to active members, the unchanged
  member staying valid even if deactivated — by updating the document's
  `applicant_id` in the same transaction (the file follows its document; one row
  changes owner, nothing is orphaned).
- **Alternatives**: making the member immutable on edit (forces delete-and-re-record
  for a plain mis-attribution — and contradicts FR-008, which the spec fixes as
  editable, mirroring the leaves rule); soft deletes (the class is explicitly
  deletable-with-confirmation; plain documents already hard-delete the same way).

## Decision: deletion cascade and the staff-form interplay

- **Decision**: `postDelete` loads the credential with its document, removes the
  document row inside a transaction (the FK cascade removes the credential row —
  deleting the document *is* deleting the credential) and deletes the stored file
  after commit, behind the bootbox confirmation the JS already shows for deletes
  (FR-009). The staff form's documents pane continues to list every document —
  including credential-backed ones — and its removal path (`documents_removed[]`)
  deletes the file and row exactly the same way, cascading the credential with it;
  that is the unit rule expressed through an existing surface, not a leak (a
  confirmation already guards that flow's save).
- **Rationale**: FR-007/FR-009; one document, one file, one credential — every removal
  path agrees. The retention rule is already live: `ContactController::hasHistory()`
  counts documents, so members holding credentials are refused permanent removal with
  no new work (verified — FR-015 is inherited, only regression-guarded).
- **Alternatives**: deleting the credential row only (leaves a bare document that was
  never a plain document — confusing residue); blocking the staff-form path (adds a
  second rule for one data shape).

## Localization & RTL (inherited from 003)

- `Modules/Ruby/resources/lang/{en,ar}/credentials.php` — the full page catalog
  (leaves taxonomy): title, record button, modal titles (record/edit), member,
  document title, type, status, start/end labels, `statuses` map (upcoming/current/
  expiring/expired), `never_expires`, download label, `confirm_delete`,
  created/updated/deleted messages, validation messages (contact required/inactive,
  type, title, file, starts_at, ends_after). `words.php` replaces `visas` with
  `credentials` (Credentials / المستندات الرسمية) in both languages; the navbar
  entry re-points to `r/credentials` with `Route::is('ruby::credentials.*')` in the
  Personnel active-state list (replacing `ruby::visas.*`).
- Type names resolve per active locale through the Translatable relation (blade
  renders the modal's `<option>`s server-side; the page pushes a `types` map — id →
  name + key — for the JS badge rendering, the leaves `types` push pattern with the
  addition the dynamic ids require). Statuses render from the pushed `statuses` map;
  member names are bidi-safe via the 003 `unicode-bidi: plaintext` cell rule. The RTL
  sheets and switcher need zero page work.

## Validation & tests

- New: `CredentialPageTest` (columns, ordering, filters within scope incl. expiring
  and never-expires, the two tiers — plain member, department manager without the
  permission, manage holder, contactless viewer — no leak through the name filter,
  deactivated-member visibility, empty state, 200-without-permission, 403 on manage
  POSTs), `CredentialLifecycleTest` (record valid/never-expires/inverted/missing,
  file stored + served, edit re-derives status, preserves/replaces the file and
  reassigns members under the active-member rule, delete removes the unit and spares
  plain documents), 
  `CredentialTypeTest` (seeder shape, bilingual names, re-runnability).
- Types are seeded in tests by invoking the seeder (idempotent, so per-test seeding is
  safe inside `DatabaseTransactions`); roles follow the existing ad-hoc pattern
  (`Role::findOrCreate` + `givePermissionTo` — permissions are not seeded in tests).
- Uploads use the harness's `sampleDocument()` (`UploadedFile::fake` +
  `Storage::fake('local')`), asserting `r_documents/{filename}` existence and the
  cascade of file removal.

## Gaps this feature closes

1. The three-table schema + three models (+ `Document::credential()`).
2. `CredentialTypeSeeder` (fixed four, idempotent, EN/AR) + `manage-credentials`
   seeding.
3. Routes + `CredentialController` (scoped feed, filters, create/update, delete) +
   `CredentialRecordRequest`.
4. `credentials.blade.php` + `credential-form` modal + actions partial +
   `credentials.js` bundle.
5. Navbar: relabel Visas → Credentials + active state; word pair update.
6. Tests (3 new classes) + tenant rollout commands + bilingual/RTL e2e pass.
