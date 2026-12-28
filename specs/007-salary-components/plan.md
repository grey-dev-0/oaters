# Implementation Plan: Payroll Salary Components

**Branch**: `007-salary-components` | **Date**: 2026-12-26 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/007-salary-components/spec.md`

## Summary

Deliver the Payroll → Components page (the formerly dead `r/components` link) on the
**existing, verified-as-live schema, consumed exactly as designed — no migration
ships**: component definitions carry a type classification (`basic` / `allowance` /
`incentive`, the schema's contract of record per user decision) and a translatable
title (the departments/degrees pattern). The page mirrors the departments CRUD
anatomy — the module's precedent for a user-created translatable entity: a scoped
DataTables list (localized title, colored type label, usage count via relation
counts), a type filter, one record/edit modal with both-language title fields, and
a confirmation-guarded delete that is **refused while any salary composition or
payment references the definition** (the guard that keeps the FK cascades from
silently stripping salaries). A new `manage-payroll-components` permission seeds to
the payroll-domain distribution (general manager, financial manager, accountant —
HR roles deliberately excluded, the inverse of every previous manage permission)
while staying a first-class reassignable right; the page itself is the module's
first route to enforce the payroll view permission. Full EN/AR + RTL inherited.

## Technical Context

**Language/Version**: PHP 8.1+ (Laravel 10), Vue 3.5, Blade, Vite (rolldown), SCSS (Bootstrap 4.6)

**Primary Dependencies**: nwidart/laravel-modules, stancl/tenancy (module routes keep the
subdomain middlewares), spatie/laravel-permission (`view-payroll` on the route group —
its first enforcement; `manage-payroll-components` on writes), astrotomic/
laravel-translatable (component titles), yajra DataTables 2, select2, bootbox

**Storage**: existing `r_payroll_components` + `r_payroll_component_locales`
(definitions + titles); read-only counts from `r_salary_components` and
`r_payment_components` (usage guard) — **no migration, no seeder data, no schema
change** (user decision, 2026-12-26)

**Testing**: PHPUnit feature tests on the staff harness (`StaffTestCase`; the module
schema is already bootstrapped by `module:migrate` — the payroll tables exist)

**Target Platform**: Laravel server-rendered page + Vue-enhanced admin UI (tenant module page)

**Project Type**: Modular monolith — an all-Ruby feature (models completed in place,
no other module touched)

**Performance Goals**: server-side pagination/filtering on the existing DataTables flow (a component vocabulary is dozens of rows — no new targets)

**Constraints**: constitution Principles I–VI; the four user decisions of
2026-12-26 (schema as-is, payroll-domain manage distribution with reassignability,
payroll view gate); duplicate refusal keyed on type + same-language title

**Scale/Scope**: 4 model completions (2 full, 2 minimal); 1 controller + 1 request
class + 1 route group (+1 GET endpoint for edit prefill); 1 view + 1 modal + 1
actions partial + 1 JS bundle; 1 lang catalog pair; 1 seeder edit (permission
matrix — excluding HR roles, the inverse distribution); navbar active state; 2 new
test classes

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

| Principle | Status | How |
|-----------|--------|-----|
| I. Bounded module ownership | ✅ | Everything lands in Ruby — the payroll schema, models, controller, request, views, strings, seeder edit, routes; no other module touched (the second consecutive all-Ruby feature) |
| II. Business Blade over generic Vue | ✅ | Business markup in `ruby::components` + `ruby::modals.component-form` + `ruby::actions.components`; generic components (`vue-datatable`, `dt-filter`, `vue-form`, `vue-field`, select2, bootbox) reused unchanged |
| III. Lava-first | ✅ | No new shared entity — payroll components are an HR/payroll concept owned by Ruby; no Lava changes |
| IV. Tenant isolation & Sapphire auth | ✅ | Routes inside the tenancy + `auth` + `can:ruby` group plus `can:view-payroll` (its first enforcement); writes behind `can:manage-payroll-components`; the permission seeds per tenant through the established idempotent seeder; the permission row itself is first-class and freely reassignable (user requirement) |
| V. Schema as contract | ✅ | The schema is the contract of record, **consumed exactly as designed** — type column, locale table, no timestamps on definitions; the models are completed in place (the leaves/credentials precedent for schema-contract skeletons); no migration ships |
| VI. Simplicity / YAGNI | ✅ | One form (no workflow — definitions are plain reference data), no seeding (organization-created vocabulary, deliberately unlike the credentials fixed types), usage counts as the only cross-table read; the dead `newFactory` references on the completed models (pointing at nonexistent factory classes) are dropped rather than kept dead |

## Project Structure

### Documentation (this feature)

```text
specs/007-salary-components/
├── spec.md                        # requirements (4 user decisions)
├── checklists/requirements.md     # 16/16
├── plan.md                        # this file
├── research.md                    # deduction + pattern decisions
├── data-model.md                  # consumed schema, rules, guard
├── quickstart.md                  # manual + automated verification
└── tasks.md                       # /speckit.tasks output
```

### Source Code (repository root)

```text
Modules/Ruby/
├── App/Http/Controllers/ComponentController.php  # NEW — index, data, fetch,
│                                                  #     create/update, delete
├── App/Http/Requests/ComponentRequest.php        # NEW — rules + handle() (departments shape)
├── App/Models/PayrollComponent.php               # EDIT — completed in place
├── App/Models/PayrollComponentLocale.php         # EDIT — completed in place
├── App/Models/SalaryComponent.php                # EDIT — minimal ($table, guarded, no timestamps)
├── App/Models/PaymentComponent.php               # EDIT — minimal (same)
├── Database/Seeders/PermissionSeeder.php         # EDIT — manage-payroll-components matrix
├── routes/routes.php                             # +components group (view + manage gates)
└── resources/
    ├── views/components.blade.php                # NEW — list + filter + toolbar
    ├── views/components/modals/component-form.blade.php  # NEW — both-language titles + type
    ├── views/actions/components.blade.php        # NEW — edit/delete (manage only)
    ├── views/master.blade.php                    # Payroll nav active state
    └── lang/{en,ar}/components.php               # NEW — page strings

resources/js/ruby/components.js                   # NEW — page bundle (Vite auto-discovers)

tests/Feature/Ruby/
├── ComponentPageTest.php                         # list, filter, usage, gates
└── ComponentLifecycleTest.php                    # create/edit/delete, duplicate, guard
```

**Structure Decision**: the departments page shape (controller + request-with-handle
+ view + modal + bundle + lang pair + seeder edit) minus the hierarchy machinery —
plus the locale-aware ordering join and the usage-count relation counts. No new
generic components, no Core-app touches, no other-module edits.

## Complexity Tracking

No constitution violations. (Rejected alternatives: seeding starter components —
the vocabulary is organization data, unlike the credentials' fixed types; storing
titles in one column per locale on the base table — the schema's locale table is
the contract; reusing the manage-notices distribution — the user chose the
payroll-domain roles; ordering via yajra's relation-join machinery (the
departments route) — a locale-scoped left join is deterministic without the
duplicate-row groupBy dance; a `key` column like credential types — nothing is
fixed here, everything is tenant data.)

## Milestones

**M0 — Models and permission (foundational)**: `PayrollComponent` completed
(Translatable, `$timestamps = false`, count relations, dead factory references
dropped), `PayrollComponentLocale` completed, `SalaryComponent`/`PaymentComponent`
minimal completions; `manage-payroll-components` in the permission matrix (GM +
financial-manager + accountant; hr-manager/hr-assistant excluded — the inverse
distribution); lang catalogs.

**M1 — The list (P1)**: routes + `ComponentController` (feed with locale-filtered
translations, usage counts, type-then-title ordering, type filter; the `getComponent`
fetch endpoint) + `components.blade.php` + `components.js` + actions partial +
navbar active state; `ComponentPageTest`.

**M2 — Record and edit (P2/P3)**: `ComponentRequest` (both-language rules, duplicate
refusal, create-or-update handle) + `component-form` modal + JS wiring;
`ComponentLifecycleTest` write paths.

**M3 — Delete and the guard (P3)**: guarded delete with the usage-explaining
refusal; lifecycle delete tests (unused deleted, composition-referenced and
payment-referenced refused).

**M4 — Wrap**: full suite + Pint; bilingual/RTL e2e pass; spec status flip.

## Testing Strategy

- **Feature tests** (`StaffTestCase`; `view-payroll` + `manage-payroll-components`
  granted ad hoc — permissions are not seeded in tests): the list renders the
  localized title (per active session locale), the colored type label and the
  usage count, ordered type-then-title; the type filter narrows exactly; a
  contactless actor without `view-payroll` is refused the page while holders
  enter; manage POSTs return 403 without the permission; create stores both
  titles (verified per locale), refuses missing type/title(s) with localized
  422s, refuses exact duplicates (type + same-language title) on create and
  edit; edit changes type/titles with the row re-rendering; delete removes an
  unreferenced definition and **refuses one referenced by a salary composition
  or a payment component** — with compositions intact; the fetch endpoint
  returns both language titles; Arabic validation messages localize.
- **Manual/e2e**: quickstart.md flow on the dockerized LEMP + Orca browser
  (EN + AR/RTL walk, the payroll view tier, both-language form).
- **Regression guards**: full suite green; Pint clean on touched files.

## Rollout

Single PR (`007-salary-components` → `main`). Deploy: `composer install` (no new
deps), `npm run production`, then per tenant re-run the permission seeder:

```bash
php artisan tenants:seed --class="Modules\\Ruby\\Database\\Seeders\\PermissionSeeder" --tenants=<id>
```

(idempotent; grants `manage-payroll-components` to general-manager /
financial-manager / accountant). **No migration, no data seeder** — the schema is
already live on every tenant and the vocabulary starts empty by design (the
empty state is the honest first screen). The page becomes the first route
enforcing `view-payroll`, whose audience is already granted in the matrix.
