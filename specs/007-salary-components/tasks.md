# Tasks: Payroll Salary Components

**Input**: Design documents from `/specs/007-salary-components/`

**Prerequisites**: plan.md (required), spec.md (required for user stories), research.md,
data-model.md, quickstart.md

**Tests**: Included per the project constitution (Development Workflow): new backend
behavior ships with PHPUnit tests.

**Organization**: Tasks grouped by user story. `[P]` = parallelizable (different files, no
dependencies with siblings in the same phase). `[US*]` maps to the spec's user stories.

---

## Phase 1: Setup (Shared Infrastructure)

- [ ] T001 [P] Complete `Modules/Ruby/App/Models/PayrollComponent.php` in place
      (data-model.md): `$table = 'r_payroll_components'`, `$guarded = ['id']`,
      `$timestamps = false`, the Translatable trait with
      `$translatedAttributes = ['title']`, and the two count relations —
      `salaryComponents()` hasMany + `paymentComponents()` hasMany (both keyed on
      `payroll_component_id`); drop the dead `HasFactory`/`newFactory` references
      (the classes exist nowhere — Constitution VI). Complete
      `Modules/Ruby/App/Models/PayrollComponentLocale.php` the same way
      (`$table`, `$timestamps = false`, `$guarded = []`).
- [ ] T002 [P] Minimal model completions for the guard's read side:
      `Modules/Ruby/App/Models/SalaryComponent.php` and
      `Modules/Ruby/App/Models/PaymentComponent.php` — each gains `$table`
      (`r_salary_components` / `r_payment_components`), `$guarded = []` and
      `$timestamps = false` (composite-key pivots, read-only here), and
      **drops its dead `HasFactory`/`newFactory` references** (the factory
      classes exist nowhere — the same Constitution VI cleanup as T001).
      `Salary` and `PayrollPayment` stay untouched.
- [ ] T003 [P] Extend `Modules/Ruby/Database/Seeders/PermissionSeeder.php`: add
      `manage-payroll-components` (guard `web`, `Permission::firstOrCreate`) with
      the **inverse distribution** (user decision, 2026-12-26) — general manager,
      financial manager and accountant hold it (the finance rows' `whereNotIn`
      exclusion lists must NOT mention it — they receive it automatically),
      while `hr-manager` and `hr-assistant`, who today receive the full list,
      gain explicit `whereNotIn('name', ['manage-payroll-components'])`
      exclusions; director/team-lead/employee unchanged. The permission stays a
      first-class reassignable right through the standard machinery.
- [ ] T004 [P] Author the page string catalogs
      `Modules/Ruby/resources/lang/{en,ar}/components.php` (the leaves
      taxonomy): title label, type label, `types` map (basic/allowance/incentive
      — Allowance/بدل, Incentive/حافز, Basic/أساسي), usage column label, new and
      edit buttons, modal titles, `confirm_delete`, `in_use` refusal message,
      `duplicate` message, success messages (created/updated/deleted), and
      validation messages (`validation_type`, `validation_title_en`,
      `validation_title_ar`). The page title/card/breadcrumb reuse
      `common::words.components`.

---

## Phase 2: Foundational (Page Skeleton)

**⚠️ Story work (T008 onward) needs T005–T007; T001–T004 feed them and are
independent of each other.**

- [ ] T005 Add the components route group to `Modules/Ruby/routes/routes.php`
      inside the `auth + can:ruby` group, the whole group behind
      `->middleware('can:view-payroll')` (its first enforcement in the module,
      FR-001): `GET /components` + `POST /components` (page + data, named
      `components.index`), `GET /components/{component}` (the edit-prefill
      fetch, numeric constraint, named `components.component`), and
      `POST /components/create`, `POST /components/update`,
      `POST /components/delete` each behind
      `->middleware('can:manage-payroll-components')` — the notices/leaves
      pattern.
- [ ] T006 Create `Modules/Ruby/App/Http/Controllers/ComponentController.php`:
      `getIndex` (view render) and `postIndex` — the feed per data-model.md:
      `PayrollComponent::with(['translations' => locale-filtered select])`
      (the departments shape — `translations.0.title` renders the title column)
      + `withCount('salaryComponents')` (the usage column,
      `vacancies_count` precedent) + `addColumn('actions',
      ruby::actions.components)`; the feed's **fixed ordering** — type
      ascending, then the active-locale title via a locale-scoped LEFT JOIN on
      the locale table (ordering only — `select('r_payroll_components.*')`, no
      attribute pollution, no groupBy); the type filter (`whereIn('type')`)
      with the F-104 column-key guard convention.
- [ ] T007 Fix `Modules/Ruby/resources/views/master.blade.php`: give the Payroll
      nav group its active state — `@if(Route::is('ruby::components.*')) active
      @endif` on the parent nav-item and `@if(Route::is('ruby::components.
      index')) active @endif` on the Components child (the personnel pattern;
      the Payroll group has no active check today).

---

## Phase 3: US1 — Review the Component Definitions (P1)

- [ ] T008 [P] Author `Modules/Ruby/resources/views/components.blade.php` on the
      departments/leaves anatomy: breadcrumb + card (color per the module
      palette) with the New toolbar button inside
      `@can('manage-payroll-components')`; `vue-datafilter` with the type
      select filter (values basic/allowance/incentive localized, the leaves
      type-filter shape); `vue-datatable` (default sort `[[1, 'asc']]` — type)
      with columns title (`translations.0.title`, `:orderable="false"`,
      `:searchable="false"` — a translated attribute is not a base column),
      type (`:data="renderType"`), usage (`salary_components_count`,
      `:searchable="false"`), actions; the `component-form` modals mounted
      inside `@can`; the scripts push (`locale` with the `types` map — the
      leaves pattern).
- [ ] T009 [P] Author `Modules/Ruby/resources/views/actions/components.blade.php`:
      the actions partial (vue-template) — edit and delete spans inside
      `@can('manage-payroll-components')`, `ml-2` spacing, wired to
      `editComponent` / `deleteComponent`.
- [ ] T010 Create `resources/js/ruby/components.js` on the departments/leaves
      skeleton: renderers — type (label + color from the pushed `types` map:
      basic `text-primary`, allowance `text-info`, incentive
      `text-success`), usage cell passthrough; `submit` (form → toast →
      `dataTable.draw()`); `recordComponent` (modal + form reset);
      `editComponent` (row → fetch `GET /components/{id}` → reset with
      `'en[title]': response.title_en, 'ar[title]': response.title_ar`, type);
      `deleteComponent` (bootbox `confirm_delete` → runAction);
      `runAction`/`actionError` (danger toast on 422s); `renderActions`
      wiring (renderVueTemplate with the handlers).
- [ ] T011 Create `tests/Feature/Ruby/ComponentPageTest.php` on the
      `CredentialPageTest` pattern (staff harness; grant `view-payroll` +
      `manage-payroll-components` ad hoc; **run `npm run development` first** —
      the Vite manifest must include the new `components.js` bundle before the
      page renders, the 006 lesson): the list renders
      the localized title (under both session locales), the type label and
      the usage count, ordered type-then-title; the type filter narrows
      exactly; usage counts reflect seeded compositions; the page is refused
      (403) without `view-payroll` and open with it; manage POSTs return 403
      without the permission while the page and feed stay open to view
      holders; the empty state renders on a clean vocabulary.

---

## Phase 4: US2/US3 — Record and Edit the Definitions (P2/P3)

- [ ] T012 Create `Modules/Ruby/App/Http/Requests/ComponentRequest.php` (the
      DepartmentRequest shape — `rules()` + `handle()` doing create-or-update
      through Translatable's nested arrays): rules — `type` required
      `in:basic,allowance,incentive`; `en.title` / `ar.title` required string
      min 3 max 255; on update `id` required exists; the **duplicate rule**
      (FR-008, server-side in `handle()`): refuse when another definition of
      the same type holds the same title in the same language (excluding the
      edited id) with the localized `ruby::components.duplicate` message;
      every other message localized from `ruby::components`.
- [ ] T013 Implement `ComponentController::getComponent` (route-model binding;
      returns `id`, `type`, `title_en`, `title_ar` — both titles set
      explicitly from the translations, no current-locale guessing) and
      `postCreateOrUpdate` (delegate to `ComponentRequest::handle()`).
- [ ] T014 [P] Author
      `Modules/Ruby/resources/views/components/modals/component-form.blade.php`
      (used for record **and** edit — the department-form shape): hidden `id`
      on edit; the type select; the `en[title]` and `ar[title]` text fields
      labeled with `common::words.name` + the language words (the departments
      labels); footer cancel/save — `vue-form` action points to create or
      update.
- [ ] T015 Create `tests/Feature/Ruby/ComponentLifecycleTest.php` (staff
      harness; manage permission granted ad hoc): create stores the type and
      both titles (assert each locale row) and lists the row; missing type /
      English title / Arabic title refuse with localized 422s (Arabic session
      for one); the exact duplicate (same type + same-language title) refused
      on create and on edit, while the same title under a different type is
      accepted; edit changes type and titles with the row re-rendering; the
      fetch endpoint returns both language titles for an existing component.

---

## Phase 5: US4 — Delete and the Usage Guard (P3)

- [ ] T016 Implement `ComponentController::postDelete` (data-model.md): load the
      definition; **refuse** with the localized `ruby::components.in_use`
      message while `salaryComponents()->exists()` OR
      `paymentComponents()->exists()` (compositions intact — the FK cascade
      guard, FR-007/SC-003); otherwise delete the definition (its locale rows
      cascade away) and return the localized `deleted` response.
- [ ] T017 Extend `ComponentLifecycleTest.php` with the delete paths: an
      unreferenced definition is removed after the confirmed POST; a
      definition referenced by a salary composition (member + salary +
      `SalaryComponent::create` fixture) is **refused** with the message and
      the composition row intact; a payment-referenced definition
      (`PayrollPayment` + `PaymentComponent::create` fixture) is refused the
      same way; the guard is live — removing the composition makes the
      definition deletable.

---

## Phase 6: Wrap-Up

- [ ] T018 Run the full suite (`php artisan test`) and Pint on every touched
      file; fix regressions until green (expected: 171 existing + the new
      classes).
- [ ] T019 Run the quickstart.md validation flow (manual/e2e EN + AR/RTL walk
      on the dockerized LEMP + Orca browser — the view tier vs manage tier,
      record/edit with both-language titles, the duplicate refusal, the
      delete guard, the empty state), then mark the spec status accordingly
      (`specs/007-salary-components/spec.md`).
