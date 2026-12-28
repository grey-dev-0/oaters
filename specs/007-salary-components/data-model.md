# Data Model: Payroll Salary Components

**Feature**: 007-salary-components | **Date**: 2026-12-26

Principle V (Schema as Contract): **no migration** — the payroll schema is the
contract of record, verified live on the tenant databases, and is consumed
exactly as designed (user decision, 2026-12-26).

## Consumed entity: PayrollComponent (`r_payroll_components`, Ruby-owned)

| Field | Type | Meaning | Page usage |
|-------|------|---------|-----------|
| `id` | PK, auto-increment | Definition identity | row key; edit/delete/fetch target |
| `type` | enum `basic` / `allowance` / `incentive` | The classification — the contract of record (a `deduction` class is a future feature's one-column change, deliberately not shipped) | form input; filter; colored localized label; ordering (first key) |

No timestamps (the degrees precedent — reference data). Every row is
organization-created tenant data: nothing is seeded, everything is editable
and deletable (subject to the guard).

## Consumed entity: PayrollComponentLocale (`r_payroll_component_locales`)

| Field | Type | Meaning | Page usage |
|-------|------|---------|-----------|
| `payroll_component_id` | FK → `r_payroll_components`, cascade | The definition each title belongs to | — |
| `title` | string(255) | The definition's name in that language | form input (`en[title]` / `ar[title]`); list column (active locale); duplicate rule input; ordering (second key) |
| `locale` | string(2) | The language of the title | one row per definition per supported language (both required) |

No timestamps. Both languages are required on every write (the departments
precedent) — a definition never exists with one title missing.

## Read-only consumers (usage guard, FR-007/FR-002)

- **`r_salary_components`** (composite PK `salary_id` + `payroll_component_id`,
  `amount` float; both FKs cascade): the future Salaries page's composition
  pivot. Read here as `salaryComponents()` count — the list's usage column and
  one half of the delete guard. **Cascade analysis**: deleting a referenced
  definition would strip it from every composing salary silently — the guard
  exists precisely to prevent that (SC-003).
- **`r_payment_components`** (composite PK `payment_id` +
  `payroll_component_id`, `amount`): the future Payments feature's per-payment
  component rows. Read as `paymentComponents()` count — the other guard half.

`r_salaries` and `r_payroll_payments` are not read by this feature (their
models remain untouched skeletons).

## Model completions (in place, no schema change)

- **`PayrollComponent`**: `$table = 'r_payroll_components'`, `$guarded =
  ['id']`, `$timestamps = false`, `Translatable` with
  `$translatedAttributes = ['title']`, relations `salaryComponents()`
  hasMany + `paymentComponents()` hasMany (keyed on `payroll_component_id`).
  The dead `HasFactory`/`newFactory` references (nonexistent classes) are
  dropped.
- **`PayrollComponentLocale`**: `$table`, `$timestamps = false`,
  `$guarded = []`.
- **`SalaryComponent` / `PaymentComponent`**: minimal completions — `$table`,
  `$guarded = []`, `$timestamps = false` (composite-key pivots, read-only
  here; the count relations hydrate them).

## Validation rules

`ComponentRequest` (create + update; the DepartmentRequest shape — `rules()`
+ `handle()` performing create-or-update through Translatable's nested
locale arrays):

| Field / check | Rules | Failure message |
|---------------|-------|-----------------|
| `type` | required, `in:basic,allowance,incentive` | localized `ruby::components.validation_type` |
| `en.title` | required, string, min 3, max 255 | localized `ruby::components.validation_title_en` |
| `ar.title` | required, string, min 3, max 255 | localized `ruby::components.validation_title_ar` |
| `id` (update only) | required, `exists:r_payroll_components,id` | controller resolves the record |
| duplicate (server-side) | no *other* definition of the same type holds the same title in the same language (excluding the edited id) | localized `ruby::components.duplicate` |

Duplicate key = `type` + `locale` + `title` — so the same title under a
different type is accepted, and a different title of the same type is
accepted (the spec's edge cases).

Delete carries only `id`; the controller re-checks the guard:

```text
delete:  (bootbox-confirmed)
         if salaryComponents()->exists() or paymentComponents()->exists()
             → refuse, localized message naming the usage (compositions intact)
         else → delete the definition (and its locale rows, by FK cascade)
```

## Write flows

```text
record:  PayrollComponent::create([
             'type' => …,
             'en' => ['title' => …], 'ar' => ['title' => …],   // Translatable nested arrays
         ])                                                       // (the DegreeSeeder shape)

edit:    $component->update([
             'type' => …,
             'en' => ['title' => …], 'ar' => ['title' => …],
         ])       // replaces the locale rows; usage counts unaffected (compositions
                    // reference the id, not the titles)

delete:  guarded as above — unreferenced definitions only; locale rows cascade away
```

## Visibility and gating mapping

| Surface | Gate | Audience |
|---------|------|----------|
| Page + feed + fetch (`GET/POST /components`, `GET /components/{id}`) | `can:view-payroll` (its first route enforcement) | GM, financial manager, HR manager, HR assistant, accountant |
| Create / update / delete | `can:manage-payroll-components` | GM, financial manager, accountant (user decision) — a first-class, freely reassignable right granted through the standard permission machinery |

Permission matrix mechanics (the inverse of previous manage permissions):
the new permission joins the seeder's collect; financial-manager and
accountant receive it automatically (their `whereNotIn` exclusion lists must
not mention it); **hr-manager and hr-assistant — who today receive the full
list — gain explicit exclusions**; director, team-lead and employee receive
nothing new.

## Derived page values

| Value | Source |
|-------|--------|
| Title cell | the locale-filtered translations relation (`translations.0.title`, the departments rendering shape) |
| Type label + color | `ruby::components.types` catalogs; basic `text-primary`, allowance `text-info`, incentive `text-success` |
| Usage cell | `salary_components_count` (withCount relation count — the departments `vacancies_count` precedent) |
| Ordering | type ascending, then the active-locale title (locale-scoped left join used for ordering only; the title column itself is non-orderable) |
| Row actions | edit + delete, rendered inside `@can('manage-payroll-components')` |
| Edit prefill | `GET /components/{id}` → `title_en` / `title_ar` (both explicitly — no current-locale guessing) |
