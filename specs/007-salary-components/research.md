# Research: Payroll Salary Components

**Feature**: 007-salary-components | **Date**: 2026-12-26 | **Branch**: `007-salary-components`

## Deduction basis (live schema → design)

The payroll schema was verified against the live `maxwell` database (the user's
request — every migration has run there; all six payroll tables exist and are
empty):

- **`r_payroll_components`**: `id` increments + `type` enum(`basic`,
  `allowance`, `incentive`) — the definitions table this page manages. No
  timestamps.
- **`r_payroll_component_locales`**: `payroll_component_id` FK cascade +
  `title` + `locale` — the degrees/departments translatable pattern.
- **`r_salaries`**: PK-is-FK → `lc_contacts` + `type` enum(hourly/monthly/
  annual) — the future Salaries page's member-level salary record.
- **`r_salary_components`**: composite PK (`salary_id`, `payroll_component_id`)
  + `amount` — the composition pivot: which definitions a salary comprises.
  FKs cascade on both sides — **deleting a referenced definition would
  silently strip it from every composing salary**, the danger the delete
  guard exists for.
- **`r_payroll_payments`** / **`r_payment_components`**: payment runs and their
  per-component amounts — future features; read here only as guard references.

The navbar already links Payroll → Components (`r/components`) — dead. The
`view-payroll` permission exists in the matrix (granted to general manager,
financial manager, HR manager, HR assistant, accountant) and is enforced by no
route — this page is its first consumer (user decision, 2026-12-26). The
models exist as schema-contract skeletons: no `$table` (so `PayrollComponent`
would query a nonexistent `payroll_components` table), no relations, and
`newFactory` references pointing at factory classes that do not exist
anywhere (`Modules\Ruby\Database\Factories` ships only
Applicants/Documents/Leaves/Punches/Shifts).

## Decision: schema — consumed as-is, zero migration

- **Decision**: no migration, no seeder data. The definitions tables are the
  contract of record: the type enum is the classification vocabulary (user
  decision — kept at three classes; a `deduction` class is a future feature's
  one-column change), the locale table carries the titles, no timestamps on
  definitions (the degrees precedent — reference data needs no provenance
  timestamps).
- **Rationale**: Principle V (schema as contract) + the live-database
  verification + user decision 2026-12-26. Unlike credentials, nothing here
  is fixed or system-seeded — every definition is tenant data, created,
  edited and deleted by the organization's own users (FR-011).
- **Alternatives**: seeding starter components (Basic/Housing/Transport) —
  rejected: the vocabulary is organization data, and a wrong guess would
  need cleanup; extending the enum with `deduction` now — rejected by the
  user's decision (YAGNI until net-salary arithmetic arrives).

## Decision: page anatomy mirrors the departments page

- **Decision**: one master-rendered page (breadcrumb card + `vue-datafilter`
  with a **type select filter** + `vue-datatable`), one blade modal
  (`component-form`, used for record and edit), an `actions/components.blade.php`
  partial, one page bundle `resources/js/ruby/components.js`. The form carries
  `en[title]` / `ar[title]` text fields (the department form's
  `en[name]`/`ar[name]` shape) plus a type select.
- **Rationale**: departments are the module's precedent for exactly this
  entity class — a user-created translatable name with CRUD — so the shape,
  the two-language form and the submit/reset machinery are all proven.
- **Alternatives**: a single title field with a language toggle (more
  machinery, no precedent); per-locale rows in the list (the established
  list renders one row per entity, active locale resolved).

## Decision: models completed in place, dead references dropped

- **Decision**: `PayrollComponent` gains `$table = 'r_payroll_components'`,
  `$guarded = ['id']`, `$timestamps = false`, the Translatable trait with
  `$translatedAttributes = ['title']`, and two count relations —
  `salaryComponents()` hasMany and `paymentComponents()` hasMany (both keyed
  on `payroll_component_id`). `PayrollComponentLocale` gains `$table`,
  `$timestamps = false`, `$guarded = []`. `SalaryComponent` and
  `PaymentComponent` get minimal completions (`$table`, `$guarded`,
  `$timestamps = false`) because the count relations hydrate those models.
  The dead `use HasFactory` + `newFactory` overrides on the two completed
  models are **dropped**: they reference factory classes that exist nowhere,
  and tests create rows directly (the credentials/leaves discipline).
  `Salary` and `PayrollPayment` stay untouched skeletons — this feature
  never touches them.
- **Rationale**: Principle V's established completion precedent (`Leave`,
  `Credential`) plus Constitution VI (dead references are dropped, not
  carried); the minimal completions stop at what the feature reads.
- **Alternatives**: writing the five missing factories (nothing consumes
  them — YAGNI); completing `Salary`/`PayrollPayment` too (unread by this
  feature).

## Decision: the feed — locale-filtered translations, count column, fixed ordering

- **Decision**: `ComponentController::postIndex` builds
  `PayrollComponent::with(['translations' => locale-filtered select])`
  (the departments shape — the row's `translations.0.title` is the rendered
  title column) plus `withCount('salaryComponents')` → the
  `salary_components_count` usage column (the departments
  `vacancies_count` precedent). The feed applies its **own fixed ordering**:
  type ascending, then the active-locale title — via a locale-scoped LEFT
  JOIN on the locale table used for ordering only (`select('
  r_payroll_components.*')`, so no attribute pollution and no duplicate rows —
  no `groupBy` needed). The title column is `:orderable="false"` and
  `:searchable="false"` (a translated attribute is not a base column — the
  credentials status precedent); the type column orders natively (an enum
  column). The blade's default sort is `[[1, 'asc']]` (type).
- **Rationale**: FR-002/FR-003 + the departments rendering precedent; the
  explicit locale join gives deterministic type-then-title ordering without
  yajra's relation-join machinery, which on a HasMany relation duplicates
  rows (one per locale) and forces the `groupBy` dance the departments feed
  needs.
- **Alternatives**: ordering by type then id (contradicts FR-002's
  type-then-title); yajra's automatic relation ordering (locale-unfiltered,
  duplicate-prone); ordering in PHP (breaks server-side pagination).

## Decision: routing, gating — the first payroll-view enforcement

- **Decision**: `components` prefix inside the module's `auth + can:ruby`
  group, the whole group behind `->middleware('can:view-payroll')` (user
  decision — the payroll audience: GM, financial manager, HR manager, HR
  assistant, accountant): `GET/POST /` (page + feed), `GET /{component}`
  (the edit-prefill fetch, numeric constraint, named `components.component`),
  `POST create` / `POST update` / `POST delete` each behind
  `can:manage-payroll-components`. The navbar's Payroll group gains the
  active state (`Route::is('ruby::components.*')` on the parent,
  `ruby::components.index` on the item — the personnel pattern).
- **Rationale**: FR-001/FR-009; `view-payroll` exists in the matrix precisely
  for the payroll pages and was never enforced — this sets the audience
  pattern for the section (salaries and payments will follow).
- **Alternatives**: gating only writes (every module user could view the
  payroll vocabulary — rejected by the user's decision); a new
  `view-components` permission (duplicating `view-payroll`'s intent).

## Decision: permission — payroll-domain distribution, first-class right

- **Decision**: `PermissionSeeder` adds `manage-payroll-components`
  (`Permission::firstOrCreate`) granted to **general manager, financial
  manager and accountant** (user decision) — implemented as: the permission
  joins the collect; `financial-manager` and `accountant` already receive
  everything not in their `whereNotIn` exclusion lists (so they get it
  automatically — the lists must not mention it); **hr-manager and
  hr-assistant, who today receive the full permission list, gain explicit
  exclusions** (`whereNotIn('name', ['manage-payroll-components'])`) — the
  inverse of every previous manage permission, which excluded finance roles
  and granted HR. director/team-lead/employee keep nothing (view tier only).
  The permission row is a first-class, freely reassignable right through the
  standard spatie machinery (user requirement) — any future role-management
  capability can move it without feature changes.
- **Rationale**: FR-009 + the user's decision and reassignability note; the
  seeder's idempotent `syncPermissions` makes re-seeding safe for existing
  tenants.
- **Alternatives**: the manage-notices distribution (rejected — payroll is
  the finance domain); hardcoding role checks (violates the reassignability
  requirement).

## Decision: validation — both titles, duplicate rule, departments handle shape

- **Decision**: `ComponentRequest` (the `DepartmentRequest` shape — `rules()`
  + `handle()` doing create-or-update) with rules: `type` required
  `in:basic,allowance,incentive`; `en.title` and `ar.title` required, string,
  min 3, max 255 (the departments `en.name`/`ar.name` rules); on update `id`
  required exists. `handle()` creates/updates via the Translatable nested
  arrays (`PayrollComponent::create(['type' => ..., 'en' => ['title' => ...],
  'ar' => ['title' => ...]])` — the DegreeSeeder create shape) and returns the
  localized created/updated toast. **Duplicate rule** (server-side,
  FR-008): refuse when another definition of the *same type* holds the same
  title in the *same language* (excluding the edited record's own id) —
  checked against the locale table with a localized message.
- **Rationale**: FR-005/FR-006/FR-008 + the two precedents (departments'
  two-language rules; Translatable's nested-array writes). The duplicate key
  (type + language + title) matches the spec's edge cases: same title under
  a different type is accepted; a different title of the same type is
  accepted.
- **Alternatives**: a database unique index (the rule spans two tables —
  type on the base, title on the locale — and partial/uniqueness by language
  has no clean single index; validation-level matches the spec); min-length
  1 (mirrors departments' min 3 — consistent).

## Decision: delete — the usage guard

- **Decision**: `postDelete` loads the definition and refuses — with a
  localized, usage-explaining message — while
  `salaryComponents()->exists() OR paymentComponents()->exists()` (the
  reference counts are live, so a definition whose last reference disappears
  becomes deletable — the spec's edge case). An unreferenced definition is
  deleted after the bootbox confirmation (FR-007). The guard is the whole
  point: the schema's cascading FKs would otherwise strip the definition
  from every composing salary silently.
- **Rationale**: FR-007/SC-003 + the FK analysis above (cascade-on-delete on
  both composition tables).
- **Alternatives**: soft deletes (no column; the class is deletable);
  allowing the cascade (SC-003 forbids it explicitly).

## Decision: edit prefill — explicit both-language fetch

- **Decision**: `getComponent(PayrollComponent $component)` returns `id`,
  `type`, `title_en`, `title_ar` (both titles set explicitly from the
  translations) — the JS resets the form with
  `'en[title]': response.title_en, 'ar[title]': response.title_ar` plus the
  type select. (The departments endpoint returns the *current-locale* name
  plus `name_ar` — which prefills the English field with Arabic text under
  an Arabic session; the components endpoint returns both explicitly and
  avoids that quirk.)
- **Rationale**: FR-006 + the edit flow needs both languages regardless of
  the session locale.
- **Alternatives**: carrying both locales in the feed rows (doubles the row
  payload and breaks the single-locale rendering shape).

## Localization & RTL (inherited from 003)

- `Modules/Ruby/resources/lang/{en,ar}/components.php`: title label,
  type label + `types` map (basic/allowance/incentive), new/edit buttons and
  modal titles, usage column label, confirm_delete, created/updated/deleted
  messages, `in_use` refusal, duplicate message, validation messages (type,
  en.title, ar.title). Types: Basic/Allowance/Incentive and
  أساسي/بدل/حافز; colored labels (basic `text-primary`, allowance
  `text-info`, incentive `text-success` — the leaves types pattern). Page
  title/card/breadcrumb reuse `common::words.components` (Components /
  المكونات). Type filter values localized like leaves'. The RTL sheets and
  switcher need zero page work; mixed-direction titles are bidi-safe via
  the 003 cell rule.

## Validation & tests

- New: `ComponentPageTest` (list columns incl. the localized title under
  both session locales, ordering, type filter, usage counts on seeded
  compositions, view gate — 403 without `view-payroll`, 200 with; manage
  POSTs 403 without the permission; empty state), `ComponentLifecycleTest`
  (create stores both titles + type; missing fields localized 422s;
  duplicate refusal on create and edit — same type + same-language title;
  same title different type accepted; edit changes type/titles and the row
  re-renders; the fetch endpoint returns both titles; delete removes the
  unreferenced; delete refused for a composition-referenced and a
  payment-referenced definition with compositions intact; Arabic messages).
- Composition fixtures in tests: a member (`makeMember`) + a salary row +
  `SalaryComponent::create` (and a payment + `PaymentComponent::create`)
  attached to the definition — plain model writes, no factories.
- Roles follow the ad-hoc pattern (`Role::findOrCreate` +
  `givePermissionTo` — permissions are not seeded in tests).

## Gaps this feature closes

1. The four model completions (two full, two minimal) with dead references dropped.
2. `manage-payroll-components` in the permission matrix (the inverse
   distribution) + `view-payroll`'s first enforcement.
3. Routes + `ComponentController` (feed, fetch, create/update, guarded
   delete) + `ComponentRequest`.
4. `components.blade.php` + `component-form` modal + actions partial +
   `components.js` bundle + navbar active state.
5. Tests (2 new classes) + tenant permission re-seed + bilingual/RTL e2e pass.
